<x-static-page :heading="__('nav.rules')">
    @if ($t)
        <h2 class="text-3xl font-bold">{{ __('public.rules_eligibility') }}</h2>
        <ul class="list-disc pl-6 space-y-2">
            <li>{{ __('public.rule_squad', ['min' => $t->min_players, 'max' => $t->max_players]) }}</li>
            <li>{{ __('public.rule_imports', ['max' => $t->max_imports]) }}</li>
            <li>{{ __('public.rule_alumni', ['year' => $t->alumni_birth_year]) }}</li>
            <li>{{ __('public.rule_import', ['year' => $t->earliest_import_birth_year]) }}</li>
            <li>{{ __('public.rule_too_old', ['year' => $t->earliest_import_birth_year]) }}</li>
            <li>{{ __('public.rule_younger_alumni') }}</li>
            <li>{{ __('public.rule_one_team') }}</li>
            <li>{{ __('public.rule_documents') }}</li>
            <li>{{ __('public.rule_checkin') }}</li>
        </ul>
        <h2 class="text-3xl font-bold mt-6">{{ __('public.rules_pending') }}</h2>
        <p class="alert alert-info">{{ __('public.rules_pending_note') }}</p>
    @endif
</x-static-page>
