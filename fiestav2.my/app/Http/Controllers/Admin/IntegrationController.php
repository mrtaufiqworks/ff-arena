<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IntegrationJob;
use App\Services\AuditLogger;
use App\Services\Integration\IntegrationOutbox;
use App\Services\Vault\DocumentVault;
use App\Services\Vault\GoogleOAuthTokenStore;
use App\Services\Vault\SheetTransport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Integration health, synchronisation dashboard and Google Drive OAuth connection (spec §5.5). */
class IntegrationController extends Controller
{
    public function index(SheetTransport $sheets, DocumentVault $docs, IntegrationOutbox $outbox, GoogleOAuthTokenStore $tokens, Request $request)
    {
        $health = $request->boolean('check') ? ['sheets' => $sheets->health(), 'docs' => $docs->health()] : null;

        return view('admin.integrations', [
            'health' => $health,
            'outbox' => $outbox->health(),
            'sheetsDriver' => $sheets->driverName(),
            'docsDriver' => $docs->driverName(),
            'driveConnected' => $tokens->isConnected(),
            'driveAccount' => rescue(fn () => $tokens->connectedAccount(), null, false),
            'jobs' => IntegrationJob::whereIn('status', ['FAILED', 'PENDING', 'PROCESSING'])->orderByDesc('updated_at')->paginate(30),
        ]);
    }

    public function retry(IntegrationJob $job, IntegrationOutbox $outbox)
    {
        $ok = $outbox->retry($job);

        return back()->with($ok ? 'status' : 'error', $ok ? __('admin.sync_retried_ok') : __('admin.sync_retried_failed'));
    }

    public function runNow(IntegrationOutbox $outbox)
    {
        $s = $outbox->processDue(25);

        return back()->with('status', __('admin.sync_ran', $s));
    }

    public function connectDrive(Request $request)
    {
        $state = Str::random(40);
        $request->session()->put('ff_gdrive_state', $state);
        $query = http_build_query([
            'client_id' => config('ffarena.google.oauth_client_id'),
            'redirect_uri' => route('admin.integrations.drive.callback'),
            'response_type' => 'code',
            'scope' => GoogleOAuthTokenStore::SCOPE.' email',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function driveCallback(Request $request, GoogleOAuthTokenStore $tokens, AuditLogger $audit)
    {
        $expected = $request->session()->pull('ff_gdrive_state');
        abort_unless($expected && hash_equals($expected, (string) $request->query('state')), 403);
        abort_if(! $request->query('code'), 422, 'Authorisation was not granted.');
        $res = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'code' => $request->query('code'),
            'client_id' => config('ffarena.google.oauth_client_id'),
            'client_secret' => config('ffarena.google.oauth_client_secret'),
            'redirect_uri' => route('admin.integrations.drive.callback'),
            'grant_type' => 'authorization_code',
        ]);
        if (! $res->successful() || ! $res->json('refresh_token')) {
            return redirect()->route('admin.integrations')->with('error', __('admin.drive_connect_failed'));
        }
        $account = 'Google account';
        if ($idToken = $res->json('id_token')) {
            $payload = json_decode(base64_decode(strtr(explode('.', $idToken)[1] ?? '', '-_', '+/')), true);
            $account = $payload['email'] ?? $account;
        }
        $tokens->saveRefreshToken($res->json('refresh_token'), $account);
        $audit->log('integration.drive_connected', 'integration', 'google_drive');

        return redirect()->route('admin.integrations')->with('status', __('admin.drive_connected'));
    }

    public function disconnectDrive(GoogleOAuthTokenStore $tokens, AuditLogger $audit)
    {
        $tokens->forget();
        $audit->log('integration.drive_disconnected', 'integration', 'google_drive');

        return back()->with('status', __('admin.drive_disconnected'));
    }
}
