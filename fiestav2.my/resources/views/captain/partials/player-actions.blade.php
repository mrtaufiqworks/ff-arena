@if ($canModify && ($p->status->isEditableByCaptain() || $p->status->value === 'APPROVED'))
    <div class="mt-2 flex flex-wrap gap-2 md:mt-0">
        <a class="btn btn-ghost btn-sm" href="{{ route('captain.players.edit', $p) }}">{{ __('app.edit') }}</a>
        <form method="POST" action="{{ route('captain.players.destroy', $p) }}" data-confirm="{{ __('player.confirm_remove') }}">@csrf @method('DELETE')
            <button class="btn btn-danger btn-sm" type="submit">{{ __('app.remove') }}</button></form>
    </div>
@endif
