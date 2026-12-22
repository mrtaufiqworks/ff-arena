<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Team;
use App\Services\AuditLogger;
use App\Services\CurrentTournament;
use App\Services\Notify;
use Illuminate\Http\Request;

/** Bilingual announcements; user-entered text is never machine-translated. */
class AnnouncementController extends Controller
{
    public function index(CurrentTournament $current)
    {
        return view('admin.announcements', ['items' => Announcement::where('tournament_id', $current->require()->id)->latest()->paginate(30)]);
    }

    public function store(Request $request, CurrentTournament $current, AuditLogger $audit, Notify $notify)
    {
        $t = $current->require();
        $d = $this->validated($request);
        $a = new Announcement($d);
        $a->forceFill(['tournament_id' => $t->id, 'created_by' => $request->user()->id, 'published_at' => $request->boolean('publish') ? now() : null])->save();
        $audit->log('announcement.created', 'announcement', $a->id, null, ['audience' => $a->audience, 'published' => (bool) $a->published_at]);
        if ($a->published_at) {
            $this->notifyCaptains($t, $a, $notify);
        }

        return back()->with('status', __('announcements.saved'));
    }

    public function update(Request $request, Announcement $announcement, AuditLogger $audit)
    {
        $announcement->fill($this->validated($request))->save();
        $audit->log('announcement.updated', 'announcement', $announcement->id);

        return back()->with('status', __('announcements.saved'));
    }

    public function publish(Request $request, Announcement $announcement, AuditLogger $audit, Notify $notify)
    {
        $publish = $request->boolean('publish');
        $was = (bool) $announcement->published_at;
        $announcement->forceFill(['published_at' => $publish ? ($announcement->published_at ?? now()) : null])->save();
        $audit->log($publish ? 'announcement.published' : 'announcement.unpublished', 'announcement', $announcement->id);
        if ($publish && ! $was) {
            $this->notifyCaptains($announcement->tournament_id ? \App\Models\Tournament::find($announcement->tournament_id) : null, $announcement, $notify);
        }

        return back()->with('status', __('announcements.saved'));
    }

    public function destroy(Announcement $announcement, AuditLogger $audit)
    {
        $audit->log('announcement.deleted', 'announcement', $announcement->id);
        $announcement->delete();

        return back()->with('status', __('announcements.deleted'));
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title_en' => 'required|string|max:160', 'title_ms' => 'nullable|string|max:160',
            'body_en' => 'required|string|max:5000', 'body_ms' => 'nullable|string|max:5000',
            'audience' => 'required|in:PUBLIC,CAPTAINS,STAFF',
        ]);
    }

    private function notifyCaptains($t, Announcement $a, Notify $notify): void
    {
        if (! $t || ! in_array($a->audience, ['PUBLIC', 'CAPTAINS'], true)) {
            return;
        }
        foreach (Team::with('captain')->where('tournament_id', $t->id)->whereNotIn('status', ['DRAFT', 'REJECTED', 'WITHDRAWN'])->get() as $team) {
            $notify->captain($team, 'announcement', ['title' => $a->title_en]);
        }
    }
}
