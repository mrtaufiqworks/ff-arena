<?php

namespace App\Services\Reports;

use App\Enums\PlayerStatus;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\DisciplinaryRecord;
use App\Models\GameMatch;
use App\Models\PaymentReceipt;
use App\Models\Player;
use App\Models\Refund;
use App\Models\Standing;
use App\Models\Team;
use App\Models\Tournament;
use App\Services\Normalizers\FormulaGuard;
use App\Services\Normalizers\MyKad;
use App\Services\Registration\PaymentService;
use App\Services\Vault\PrivateDataStore;

/**
 * Report definitions (spec §33). Every report is redacted by default; when
 * $private is true (permission reports.export_private + step-up auth) the
 * player's name and full MyKad are added from the Private Data Vault.
 */
class ReportService
{
    public const REPORTS = [
        'team_registration', 'team_payments', 'outstanding_payments', 'player_summary', 'category_distribution',
        'official_squads', 'card_collection', 'attendance', 'fixtures', 'results', 'standings', 'discipline',
        'financial_summary', 'audit_summary',
    ];

    /** Reports that can include personal data when explicitly requested. */
    public const PRIVATE_CAPABLE = ['player_summary', 'official_squads', 'attendance'];

    public function __construct(private readonly PrivateDataStore $vault) {}

    /** @return array{title:string, headers:list<string>, rows:list<list<scalar|null>>} */
    public function build(Tournament $t, string $key, bool $private = false): array
    {
        $private = $private && in_array($key, self::PRIVATE_CAPABLE, true);
        $tz = $t->timezone;
        $fmtTime = fn ($d) => $d ? $d->timezone($tz)->format('Y-m-d H:i') : '';
        $money = fn ($c) => number_format(((int) $c) / 100, 2, '.', '');

        [$headers, $rows] = match ($key) {
            'team_registration' => [
                ['Team ID', 'Team', 'School', 'Status', 'Payment status', 'Players', 'Squad', 'Submitted', 'Approved'],
                Team::with(['school', 'squad'])->withCount('activePlayers')->where('tournament_id', $t->id)->orderBy('code')->get()
                    ->map(fn ($x) => [$x->code, $x->name, $x->school?->name, $x->status->value, $x->payment_status->value, $x->active_players_count,
                        $x->squad?->status->value, $fmtTime($x->submitted_at), $fmtTime($x->approved_at)])->all(),
            ],
            'team_payments' => [
                ['Team ID', 'Team', 'Receipt', 'Uploaded', 'Declared (MYR)', 'Verified (MYR)', 'Status', 'Duplicate ref flag', 'Verified at'],
                PaymentReceipt::with('team')->where('tournament_id', $t->id)->orderBy('team_id')->orderBy('uploaded_at')->get()
                    ->map(fn ($r) => [$r->team->code, $r->team->name, $r->code, $fmtTime($r->uploaded_at), $r->declared_amount_cents !== null ? $money($r->declared_amount_cents) : '',
                        $r->verified_amount_cents !== null ? $money($r->verified_amount_cents) : '', $r->status->value, $r->duplicate_ref_flag ? 'YES' : '', $fmtTime($r->verified_at)])->all(),
            ],
            'outstanding_payments' => [
                ['Team ID', 'Team', 'Status', 'Payment status', 'Verified (MYR)', 'Fee (MYR)', 'Outstanding (MYR)'],
                Team::where('tournament_id', $t->id)->whereNotIn('status', ['DRAFT', 'REJECTED', 'WITHDRAWN'])->whereNotIn('payment_status', ['VERIFIED', 'OVERPAID', 'REFUNDED'])->orderBy('code')->get()
                    ->map(fn ($x) => [$x->code, $x->name, $x->status->value, $x->payment_status->value, $money($x->verified_amount_cents), $money($t->fee_cents), $money(max(0, $t->fee_cents - $x->verified_amount_cents))])->all(),
            ],
            'player_summary' => $this->players($t, $private, null),
            'official_squads' => $this->players($t, $private, 'LOCKED'),
            'category_distribution' => [
                ['Team ID', 'Team', 'Alumni', 'Import', 'Total active', 'Approved'],
                Team::where('tournament_id', $t->id)->where('status', 'APPROVED')->orderBy('code')->get()->map(function ($x) {
                    $a = $x->activePlayers()->get();

                    return [$x->code, $x->name, $a->where('category.value', 'ALUMNI')->count(), $a->where('category.value', 'IMPORT')->count(), $a->count(), $a->where('status', PlayerStatus::APPROVED)->count()];
                })->all(),
            ],
            'card_collection' => [
                ['Team ID', 'Team', 'Player ID', 'Card status', 'Credential version'],
                Player::with(['team', 'card'])->where('tournament_id', $t->id)->whereIn('status', ['APPROVED', 'SUSPENDED'])->orderBy('team_id')->orderBy('home_jersey')->get()
                    ->map(fn ($p) => [$p->team->code, $p->team->name, $p->code, $p->card?->status->value ?? 'NONE', $p->card?->current_version])->all(),
            ],
            'attendance' => $this->attendance($t, $private),
            'fixtures' => [
                ['Match', 'Stage', 'Group', 'Kick-off', 'Court', 'Home', 'Away', 'Status'],
                GameMatch::with(['home', 'away', 'court', 'group'])->where('tournament_id', $t->id)->orderBy('scheduled_at')->get()
                    ->map(fn ($m) => [$m->code, $m->stage, $m->group?->name, $fmtTime($m->scheduled_at), $m->court?->name, $m->home?->name, $m->away?->name, $m->status])->all(),
            ],
            'results' => [
                ['Match', 'Stage', 'Home', 'Score', 'Away', 'Penalties', 'Status', 'Approved at'],
                GameMatch::with(['home', 'away'])->where('tournament_id', $t->id)->whereIn('status', GameMatch::DONE)->orderBy('scheduled_at')->get()
                    ->map(fn ($m) => [$m->code, $m->stage, $m->home?->name, $m->home_score.'-'.$m->away_score, $m->away?->name,
                        $m->home_penalties !== null ? $m->home_penalties.'-'.$m->away_penalties : '', $m->status, $fmtTime($m->approved_at)])->all(),
            ],
            'standings' => [
                ['Group', 'Pos', 'Team', 'P', 'W', 'D', 'L', 'GF', 'GA', 'GD', 'Pts'],
                Standing::with(['team'])->join('tournament_groups', 'tournament_groups.id', '=', 'standings.tournament_group_id')
                    ->where('tournament_groups.tournament_id', $t->id)->orderBy('tournament_groups.sort_order')->orderBy('standings.position')
                    ->get(['standings.*', 'tournament_groups.name as group_name'])
                    ->map(fn ($s) => [$s->group_name, $s->position, $s->team->name, $s->played, $s->won, $s->drawn, $s->lost, $s->goals_for, $s->goals_against, $s->goal_difference, $s->points])->all(),
            ],
            'discipline' => [
                ['Recorded', 'Player ID', 'Team', 'Type', 'Matches suspended', 'Source', 'Match', 'Active', 'Notes'],
                DisciplinaryRecord::with(['player.team', 'match'])->where('tournament_id', $t->id)->orderBy('created_at')->get()
                    ->map(fn ($r) => [$fmtTime($r->created_at), $r->player->code, $r->player->team->name, $r->type, $r->matches_suspended, $r->source, $r->match?->code, $r->is_active ? 'YES' : 'NO', $r->notes])->all(),
            ],
            'financial_summary' => $this->financial($t, $money),
            'audit_summary' => [
                ['Action', 'Count', 'First', 'Last'],
                AuditLog::selectRaw('action, COUNT(*) as n, MIN(created_at) as first_at, MAX(created_at) as last_at')->groupBy('action')->orderBy('action')->get()
                    ->map(fn ($r) => [$r->action, $r->n, $r->first_at, $r->last_at])->all(),
            ],
            default => abort(404),
        };

        return ['title' => __('reports.r_'.$key), 'headers' => $headers, 'rows' => $rows];
    }

    /** RFC 4180 CSV with UTF-8 BOM (opens correctly in Excel); every cell guarded against formula injection. */
    public function csv(array $report): string
    {
        $h = fopen('php://temp', 'w+');
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, FormulaGuard::row($report['headers']), ',', '"', '');
        foreach ($report['rows'] as $row) {
            fputcsv($h, FormulaGuard::row(array_map(fn ($v) => $v === null ? '' : (string) $v, $row)), ',', '"', '');
        }
        rewind($h);
        $out = stream_get_contents($h);
        fclose($h);

        return $out;
    }

    private function players(Tournament $t, bool $private, ?string $squadStatus): array
    {
        $q = Player::with(['team', 'originalSchool'])->where('tournament_id', $t->id)->whereIn('status', PlayerStatus::activeValues());
        if ($squadStatus) {
            $q->whereHas('team.squad', fn ($s) => $s->where('status', $squadStatus))->where('status', PlayerStatus::APPROVED->value);
        }
        $players = $q->orderBy('team_id')->orderBy('home_jersey')->get();
        $priv = $private ? $this->vault->getMany('PRIVATE_PLAYERS', $players->pluck('id')->all()) : [];
        $headers = ['Team ID', 'Team', 'Player ID', 'Category', 'Birth year', 'HOME', 'AWAY', 'Original school', 'Status', 'MyKad'];
        if ($private) {
            array_splice($headers, 3, 0, ['Full name']);
        }
        $rows = $players->map(function ($p) use ($private, $priv, $t) {
            $mykad = $private && isset($priv[$p->id]['mykad']) ? (MyKad::parse($priv[$p->id]['mykad'], $t->dateInZone())['value']?->formatted() ?? '') : $p->maskedMyKad();
            $row = [$p->team->code, $p->team->name, $p->code, $p->category->value, $p->birth_year, $p->home_jersey, $p->away_effective, $p->originalSchoolLabel(), $p->status->value, $mykad];
            if ($private) {
                array_splice($row, 3, 0, [$priv[$p->id]['full_name'] ?? '']);
            }

            return $row;
        })->all();

        return [$headers, $rows];
    }

    private function attendance(Tournament $t, bool $private): array
    {
        $rows = Attendance::with(['player.team', 'verifier'])->where('tournament_id', $t->id)->orderBy('checked_in_at')->get();
        $priv = $private ? $this->vault->getMany('PRIVATE_PLAYERS', $rows->pluck('player_id')->unique()->all()) : [];
        $headers = ['Player ID', 'Team', 'Checked in', 'Method', 'Verified by', 'Status', 'Reversal reason'];
        if ($private) {
            array_splice($headers, 1, 0, ['Full name']);
        }

        return [$headers, $rows->map(function ($a) use ($private, $priv, $t) {
            $r = [$a->player->code, $a->player->team->name, $a->checked_in_at->timezone($t->timezone)->format('Y-m-d H:i'), $a->method, $a->verifier?->code, $a->status, $a->reversal_reason];
            if ($private) {
                array_splice($r, 1, 0, [$priv[$a->player_id]['full_name'] ?? '']);
            }

            return $r;
        })->all()];
    }

    private function financial(Tournament $t, callable $money): array
    {
        $verified = (int) PaymentReceipt::where('tournament_id', $t->id)->where('status', 'VERIFIED')->sum('verified_amount_cents');
        $pending = (int) PaymentReceipt::where('tournament_id', $t->id)->where('status', 'PENDING_VERIFICATION')->sum('declared_amount_cents');
        $refunded = (int) Refund::where('tournament_id', $t->id)->sum('amount_cents');
        $approved = Team::where('tournament_id', $t->id)->where('status', 'APPROVED')->count();

        return [['Item', 'Value'], [
            ['Registration fee (MYR)', $money($t->fee_cents)],
            ['Approved teams', $approved],
            ['Expected from approved teams (MYR)', $money($approved * $t->fee_cents)],
            ['Verified receipts total (MYR)', $money($verified)],
            ['Declared, awaiting verification (MYR)', $money($pending)],
            ['Refunds recorded (MYR)', $money($refunded)],
            ['Net verified (MYR)', $money($verified - $refunded)],
            ['Overpaid teams', Team::where('tournament_id', $t->id)->where('payment_status', 'OVERPAID')->count()],
            ['Generated', now()->timezone($t->timezone)->format('Y-m-d H:i')],
        ]];
    }
}
