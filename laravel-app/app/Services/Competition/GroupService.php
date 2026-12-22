<?php

namespace App\Services\Competition;

use App\Enums\TeamStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\GameMatch;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Group creation and draws (manual and randomised). */
class GroupService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Create N groups named A, B, C… (only when no group fixtures exist yet). */
    public function createGroups(Tournament $t, int $count, int $qualifiers): void
    {
        if ($count < 1 || $count > 26) {
            throw new BusinessRuleException(__('competition.group_count_invalid'));
        }
        $this->assertNoFixtures($t);
        DB::transaction(function () use ($t, $count, $qualifiers) {
            TournamentGroup::where('tournament_id', $t->id)->delete();
            for ($i = 0; $i < $count; $i++) {
                TournamentGroup::create(['tournament_id' => $t->id, 'name' => 'GROUP '.chr(65 + $i), 'sort_order' => $i, 'qualifiers' => $qualifiers]);
            }
        });
        $this->audit->log('groups.created', 'tournament', $t->id, null, ['count' => $count, 'qualifiers' => $qualifiers]);
    }

    /** Teams eligible for the draw: approved teams. */
    public function eligibleTeams(Tournament $t)
    {
        return Team::where('tournament_id', $t->id)->where('status', TeamStatus::APPROVED->value)->orderBy('name')->get();
    }

    /** Randomised draw using a CSPRNG shuffle; balanced group sizes. */
    public function randomDraw(Tournament $t): void
    {
        $this->assertNoFixtures($t);
        $groups = TournamentGroup::where('tournament_id', $t->id)->orderBy('sort_order')->get();
        if ($groups->isEmpty()) {
            throw new BusinessRuleException(__('competition.no_groups'));
        }
        $teams = $this->eligibleTeams($t)->all();
        for ($i = count($teams) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$teams[$i], $teams[$j]] = [$teams[$j], $teams[$i]];
        }
        DB::transaction(function () use ($groups, $teams) {
            DB::table('group_teams')->whereIn('tournament_group_id', $groups->pluck('id'))->delete();
            foreach ($teams as $i => $team) {
                $g = $groups[$i % $groups->count()];
                DB::table('group_teams')->insert(['tournament_group_id' => $g->id, 'team_id' => $team->id, 'seed' => intdiv($i, $groups->count()) + 1, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->audit->log('groups.random_draw', 'tournament', $t->id, null, ['teams' => count($teams)]);
    }

    /** Manual assignment: $assignments = [team_id => group_id|null]. */
    public function assign(Tournament $t, array $assignments): void
    {
        $this->assertNoFixtures($t);
        $groupIds = TournamentGroup::where('tournament_id', $t->id)->pluck('id')->all();
        $teamIds = $this->eligibleTeams($t)->pluck('id')->all();
        DB::transaction(function () use ($assignments, $groupIds, $teamIds) {
            DB::table('group_teams')->whereIn('tournament_group_id', $groupIds)->delete();
            $seed = [];
            foreach ($assignments as $teamId => $groupId) {
                if (! $groupId || ! in_array((int) $groupId, $groupIds, true) || ! in_array($teamId, $teamIds, true)) {
                    continue;
                }
                $seed[$groupId] = ($seed[$groupId] ?? 0) + 1;
                DB::table('group_teams')->insert(['tournament_group_id' => (int) $groupId, 'team_id' => $teamId, 'seed' => $seed[$groupId], 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->audit->log('groups.manual_draw', 'tournament', $t->id);
    }

    public function setPublished(Tournament $t, bool $published): void
    {
        TournamentGroup::where('tournament_id', $t->id)->update(['is_published' => $published]);
        $this->audit->log($published ? 'groups.published' : 'groups.unpublished', 'tournament', $t->id);
    }

    private function assertNoFixtures(Tournament $t): void
    {
        if (GameMatch::where('tournament_id', $t->id)->where('stage', 'GROUP')->exists()) {
            throw new BusinessRuleException(__('competition.groups_locked_by_fixtures'));
        }
    }
}
