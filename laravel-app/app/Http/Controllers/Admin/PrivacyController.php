<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataRequest;
use App\Models\Player;
use App\Services\AuditLogger;
use App\Services\CurrentTournament;
use App\Services\Notify;
use App\Services\Privacy\RetentionService;
use App\Services\Vault\PrivateDataStore;
use Illuminate\Http\Request;

/** Data-subject requests and retention (spec §28). */
class PrivacyController extends Controller
{
    public function requests()
    {
        return view('admin.data-requests', ['requests' => DataRequest::with(['requester', 'player.team'])->orderByRaw("CASE WHEN status IN ('OPEN','IN_PROGRESS') THEN 0 ELSE 1 END")->latest()->paginate(30)]);
    }

    public function respond(Request $request, DataRequest $dataRequest, AuditLogger $audit, Notify $notify)
    {
        $d = $request->validate(['status' => 'required|in:IN_PROGRESS,COMPLETED,REJECTED', 'response' => 'required|string|min:5|max:2000']);
        $dataRequest->forceFill(['status' => $d['status'], 'response' => $d['response'], 'handled_by' => $request->user()->id, 'handled_at' => now()])->save();
        $audit->log('privacy.request_'.strtolower($d['status']), 'data_request', $dataRequest->id);
        $notify->user($dataRequest->requester, 'data_request_updated', ['status' => __('privacy.st_'.$d['status'])]);

        return back()->with('status', __('privacy.request_updated'));
    }

    /** Subject access export: one player's private record as JSON (step-up auth + audit). */
    public function exportPlayer(Player $player, PrivateDataStore $vault, AuditLogger $audit)
    {
        $audit->log('privacy.subject_export', 'player', $player->id);
        $data = [
            'player_id' => $player->code, 'team' => $player->team->name, 'category' => $player->category->value, 'status' => $player->status->value,
            'birth_year' => $player->birth_year, 'home_jersey' => $player->home_jersey, 'away_jersey' => $player->away_effective,
            'private_record' => collect($vault->get('PRIVATE_PLAYERS', $player->id) ?? [])->except(['record_id'])->all(),
            'documents' => $player->only(['photo_document_id', 'certificate_document_id', 'guardian_document_id']),
            'exported_at' => now()->toIso8601String(),
        ];

        return response()->json($data, 200, ['Content-Disposition' => 'attachment; filename="'.$player->code.'-data.json"', 'Cache-Control' => 'no-store, private'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function purgePlayer(Request $request, Player $player, RetentionService $retention)
    {
        $request->validate(['confirm' => 'required|in:'.$player->code, 'reason' => 'required|string|min:5|max:300']);
        abort_if($player->status->value === 'APPROVED' && $player->team->squad?->status->value === 'LOCKED' && ! $player->tournament->endsAt()->isPast(), 422, __('privacy.purge_locked'));
        $retention->purgePlayer($player, $request->user(), $request->input('reason'));
        app(\App\Services\Integration\IntegrationOutbox::class)->processDue(20);

        return back()->with('status', __('privacy.player_purged'));
    }

    public function retention(CurrentTournament $current, RetentionService $retention)
    {
        $t = $current->require();

        return view('admin.privacy', ['t' => $t, 'due' => $retention->dueAt($t), 'isDue' => $retention->isDue($t), 'preview' => $retention->preview($t),
            'players' => Player::with('team')->where('tournament_id', $t->id)->whereNull('personal_data_purged_at')->orderBy('code')->get()]);
    }

    public function purgeTournament(Request $request, CurrentTournament $current, RetentionService $retention)
    {
        $t = $current->require();
        $request->validate(['confirm' => 'required|in:DELETE '.$t->edition]);
        abort_unless($retention->isDue($t) || $request->boolean('early'), 422, __('privacy.not_due'));
        $stats = $retention->purgeTournament($t, $request->user());

        return back()->with('status', __('privacy.purged', $stats));
    }
}
