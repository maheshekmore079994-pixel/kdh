<div x-data="dateCalculator" wire:ignore x-cloak>
    <x-page-header :title="__('Age & date calculator')" :subtitle="__('Age as on a date, days between dates, deadlines and eligibility cut-offs for forms. Nothing is stored.')" :backHref="route('tools.index')" :backLabel="__('Operator Tools')" />

    <div class="grid gap-4 md:grid-cols-2">
        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
            <flux:heading size="lg">{{ __('Age as on a date') }}</flux:heading>
            <flux:text class="mt-1 text-xs">{{ __('Admission, exam, voter and pension forms ask for completed age on a reference date.') }}</flux:text>
            <div class="mt-3 grid grid-cols-2 gap-3">
                <label class="block text-sm font-medium">{{ __('Date of birth') }}<input type="date" x-model="dob" data-date-dob class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900"></label>
                <label class="block text-sm font-medium">{{ __('As on') }}<input type="date" x-model="asOn" class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900"></label>
            </div>
            <div class="mt-2 flex flex-wrap gap-1.5 text-xs">
                <button type="button" class="rounded-md border border-zinc-300 px-2 py-0.5 dark:border-zinc-600" x-on:click="asOn = today">{{ __('Today') }}</button>
                <button type="button" class="rounded-md border border-zinc-300 px-2 py-0.5 dark:border-zinc-600" x-on:click="asOn = nextQualifying" x-text="'{{ __('Next voter qualifying date') }} (' + fmt(nextQualifying) + ')'"></button>
            </div>
            <p class="mt-3 rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-900" data-date-age x-text="ageMessage || '{{ __('Enter a date of birth.') }}'"></p>
            <p class="mt-1 text-xs text-zinc-500" x-show="dob && age" x-text="`Born on a ${weekday(dob)}`"></p>
        </section>

        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
            <flux:heading size="lg">{{ __('Days between two dates') }}</flux:heading>
            <flux:text class="mt-1 text-xs">{{ __('Validity left on a document, days since an application, notice periods.') }}</flux:text>
            <div class="mt-3 grid grid-cols-2 gap-3">
                <label class="block text-sm font-medium">{{ __('From') }}<input type="date" x-model="from" class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900"></label>
                <label class="block text-sm font-medium">{{ __('To') }}<input type="date" x-model="to" class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900"></label>
            </div>
            <p class="mt-3 rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-900" x-text="betweenMessage || '{{ __('Enter both dates.') }}'"></p>
        </section>

        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
            <flux:heading size="lg">{{ __('Add or subtract time') }}</flux:heading>
            <flux:text class="mt-1 text-xs">{{ __('Expiry dates (e.g. passport valid 10 years), follow-up dates, last date to apply. Use negative numbers to go back.') }}</flux:text>
            <div class="mt-3 grid grid-cols-4 gap-3">
                <label class="col-span-4 block text-sm font-medium sm:col-span-1">{{ __('Start date') }}<input type="date" x-model="base" class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900"></label>
                <label class="block text-sm font-medium">{{ __('Years') }}<input type="number" x-model.number="years" class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900"></label>
                <label class="block text-sm font-medium">{{ __('Months') }}<input type="number" x-model.number="months" class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900"></label>
                <label class="block text-sm font-medium">{{ __('Days') }}<input type="number" x-model.number="days" class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900"></label>
            </div>
            <p class="mt-3 rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-900" x-text="added ? `${fmt(added)} (${weekday(added)})` : '{{ __('Enter a start date.') }}'"></p>
        </section>

        <section class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-800">
            <flux:heading size="lg">{{ __('Minimum-age cut-off') }}</flux:heading>
            <flux:text class="mt-1 text-xs">{{ __('Latest date of birth that still qualifies, e.g. 18 years on the voter qualifying date or 21 for a marriage/licence rule.') }}</flux:text>
            <div class="mt-3 grid grid-cols-2 gap-3">
                <label class="block text-sm font-medium">{{ __('Minimum age (years)') }}<input type="number" min="0" max="150" x-model.number="minAge" class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900"></label>
                <label class="block text-sm font-medium">{{ __('As on') }}<input type="date" x-model="minAgeOn" class="mt-1 w-full rounded-lg border border-zinc-300 px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-900"></label>
            </div>
            <p class="mt-3 rounded-lg bg-zinc-50 p-3 text-sm dark:bg-zinc-900" x-text="latestDob ? `Born on or before ${fmt(latestDob)}` : '{{ __('Enter an age and a date.') }}'"></p>
        </section>
    </div>
</div>
