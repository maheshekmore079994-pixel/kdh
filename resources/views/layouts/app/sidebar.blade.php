<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-paper text-zinc-900 dark:bg-zinc-900 dark:text-zinc-100">
        @php($user = auth()->user())
        @php($attention = app(\App\Services\AttentionService::class)->counts())
        @php($canCounter = $user->can('billing') || $user->can('jobs') || $user->can('customers'))
        @php($canMoney = $user->can('billing') || $user->can('expenses'))
        @php($canStock = $user->can('inventory') || $user->can('purchases'))
        @php($canAdmin = $user->can('settings') || $user->can('users'))

        <flux:sidebar sticky collapsible="mobile" class="dark kdh-sidebar border-e border-white/5">
            <flux:sidebar.header class="pb-1">
                <a href="{{ route('dashboard') }}" wire:navigate class="flex min-w-0 items-center gap-2.5 px-1 py-1" aria-label="{{ setting('business.name', config('app.name')) }}">
                    <img src="{{ asset('images/brand/kdh-mark.png') }}" alt="" class="h-9 w-auto shrink-0 object-contain" />
                    <span class="min-w-0 leading-none">
                        <span class="block truncate font-display text-[13px] font-extrabold tracking-[0.08em] text-white">KHADAVLI</span>
                        <span class="mt-0.5 block truncate font-display text-[11px] font-bold tracking-[0.14em] text-gold-300">DIGITAL HUB</span>
                    </span>
                </a>
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <div class="px-2 pb-1">
                <button type="button" x-data x-on:click="$dispatch('kdh-palette-open')"
                        class="flex h-10 w-full items-center gap-2.5 rounded-lg bg-white/[7%] px-3 text-sm text-zinc-400 transition hover:bg-white/10 hover:text-white">
                    <flux:icon.magnifying-glass class="size-4" />
                    <span class="flex-1 truncate text-start">{{ __('Mobile, job, bill…') }}</span>
                    <x-kbd>Ctrl+K</x-kbd>
                </button>
            </div>

            <flux:sidebar.nav>
                <flux:sidebar.item icon="squares-2x2" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                    {{ __('Dashboard') }}
                </flux:sidebar.item>

                @if($canCounter)
                    <div class="kdh-nav-label">{{ __('Counter') }}</div>
                    @can('billing')
                        <flux:sidebar.item icon="banknotes" :href="route('pos')" :current="request()->routeIs('pos')" wire:navigate>{{ __('New bill') }}</flux:sidebar.item>
                    @endcan
                    @can('jobs')
                        <flux:sidebar.item icon="briefcase" :href="route('jobs.index')" :current="request()->routeIs('jobs.*')" :badge="$attention['open_jobs'] ?: null" :badge-color="$attention['overdue_jobs'] ? 'red' : 'amber'" wire:navigate>{{ __('Jobs') }}</flux:sidebar.item>
                        <flux:sidebar.item icon="printer" :href="route('scan-print.index')" :current="request()->routeIs('scan-print.*')" :badge="$attention['scan_print_waiting'] ?: null" badge-color="sky">{{ __('Scan & Print') }}</flux:sidebar.item>
                    @endcan
                    @can('customers')
                        <flux:sidebar.item icon="users" :href="route('customers.index')" :current="request()->routeIs('customers.*')" wire:navigate>{{ __('Customers') }}</flux:sidebar.item>
                    @endcan
                @endif

                @if($canMoney)
                    <div class="kdh-nav-label">{{ __('Money') }}</div>
                    @can('billing')
                        <flux:sidebar.item icon="document-text" :href="route('invoices.index')" :current="request()->routeIs('invoices.*')" wire:navigate>{{ __('Invoices') }}</flux:sidebar.item>
                        <flux:sidebar.item icon="currency-rupee" :href="route('payments.index')" :current="request()->routeIs('payments.*')" wire:navigate>{{ __('Payments') }}</flux:sidebar.item>
                    @endcan
                    @can('expenses')
                        <flux:sidebar.item icon="receipt-percent" :href="route('expenses.index')" :current="request()->routeIs('expenses.*')" wire:navigate>{{ __('Expenses') }}</flux:sidebar.item>
                    @endcan
                @endif

                @if($canStock)
                    <div class="kdh-nav-label">{{ __('Stock') }}</div>
                    @can('inventory')
                        <flux:sidebar.item icon="cube" :href="route('products.index')" :current="request()->routeIs('products.*')" :badge="$attention['low_stock'] ?: null" badge-color="red" wire:navigate>{{ __('Products') }}</flux:sidebar.item>
                        <flux:sidebar.item icon="archive-box" :href="route('stock.index')" :current="request()->routeIs('stock.*')" wire:navigate>{{ __('Stock movements') }}</flux:sidebar.item>
                    @endcan
                    @can('purchases')
                        <flux:sidebar.item icon="shopping-cart" :href="route('purchases.index')" :current="request()->routeIs('purchases.*')" wire:navigate>{{ __('Purchases') }}</flux:sidebar.item>
                        <flux:sidebar.item icon="truck" :href="route('suppliers.index')" :current="request()->routeIs('suppliers.*')" wire:navigate>{{ __('Suppliers') }}</flux:sidebar.item>
                    @endcan
                @endif

                <div class="kdh-nav-label">{{ __('Help & tools') }}</div>
                @can('reports')
                    <flux:sidebar.item icon="chart-bar" :href="route('reports.index')" :current="request()->routeIs('reports.*')" wire:navigate>{{ __('Reports') }}</flux:sidebar.item>
                @endcan
                <flux:sidebar.item icon="book-open" :href="route('knowledge.index')" :current="request()->routeIs('knowledge.*')" wire:navigate>{{ __('Service Help') }}</flux:sidebar.item>
                <flux:sidebar.item icon="currency-rupee" :href="route('rate-card')" :current="request()->routeIs('rate-card')" wire:navigate>{{ __('Rate card') }}</flux:sidebar.item>
                <flux:sidebar.item icon="wrench-screwdriver" :href="route('tools.index')" :current="request()->routeIs('tools.*')" wire:navigate>{{ __('Operator Tools') }}</flux:sidebar.item>
                @can('website')
                    <flux:sidebar.item icon="inbox" :href="route('enquiries.index')" :current="request()->routeIs('enquiries.*')" :badge="$attention['new_enquiries'] ?: null" badge-color="amber" wire:navigate>{{ __('Enquiries') }}</flux:sidebar.item>
                @endcan

                @if($canAdmin)
                    <div class="kdh-nav-label">{{ __('Settings') }}</div>
                    @can('settings')
                        <flux:sidebar.item icon="clipboard-document-list" :href="route('config.catalogue')" :current="request()->routeIs('config.catalogue')" wire:navigate>{{ __('Services & prices') }}</flux:sidebar.item>
                        <flux:sidebar.group :heading="__('Configuration')" icon="cog-6-tooth" expandable :expanded="request()->routeIs('config.business', 'config.billing', 'config.website', 'config.documents', 'config.lists', 'config.scan-print', 'config.audit')">
                            <flux:sidebar.item :href="route('config.business')" :current="request()->routeIs('config.business')" wire:navigate>{{ __('Business details') }}</flux:sidebar.item>
                            <flux:sidebar.item :href="route('config.billing')" :current="request()->routeIs('config.billing')" wire:navigate>{{ __('Billing & tax') }}</flux:sidebar.item>
                            <flux:sidebar.item :href="route('config.lists')" :current="request()->routeIs('config.lists')" wire:navigate>{{ __('Lists & categories') }}</flux:sidebar.item>
                            <flux:sidebar.item :href="route('config.website')" :current="request()->routeIs('config.website')" wire:navigate>{{ __('Website content') }}</flux:sidebar.item>
                            <flux:sidebar.item :href="route('config.scan-print')" :current="request()->routeIs('config.scan-print')" wire:navigate>{{ __('Scan & Print') }}</flux:sidebar.item>
                            <flux:sidebar.item :href="route('config.documents')" :current="request()->routeIs('config.documents')" wire:navigate>{{ __('Documents & backups') }}</flux:sidebar.item>
                            <flux:sidebar.item :href="route('config.audit')" :current="request()->routeIs('config.audit')" wire:navigate>{{ __('Audit log') }}</flux:sidebar.item>
                        </flux:sidebar.group>
                    @endcan
                    @can('users')
                        <flux:sidebar.item icon="user-group" :href="route('users.index')" :current="request()->routeIs('users.*')" wire:navigate>{{ __('Users') }}</flux:sidebar.item>
                    @endcan
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            <div class="px-2 pb-2">
                <x-desktop-user-menu class="hidden lg:block" />
            </div>
        </flux:sidebar>

        <!-- Mobile header -->
        <flux:header class="kdh-no-print sticky top-0 z-20 border-b border-zinc-200 bg-white/90 backdrop-blur lg:hidden dark:border-zinc-700 dark:bg-zinc-900/90">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />
            <a href="{{ route('dashboard') }}" wire:navigate class="flex items-center gap-2">
                <img src="{{ asset('images/brand/kdh-mark.png') }}" alt="" class="h-8 w-auto object-contain" />
                <span class="font-display text-sm font-extrabold tracking-wide">KDH</span>
            </a>
            <flux:spacer />
            <button type="button" x-data x-on:click="$dispatch('kdh-palette-open')" class="me-1 grid size-9 place-items-center rounded-lg text-zinc-500 hover:bg-zinc-100 dark:hover:bg-zinc-800" aria-label="{{ __('Search') }}">
                <flux:icon.magnifying-glass class="size-5" />
            </button>
            <flux:dropdown position="top" align="end">
                <flux:profile :initials="$user->initials()" icon-trailing="chevron-down" />
                <flux:menu>
                    <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                        <flux:avatar :name="$user->name" :initials="$user->initials()" />
                        <div class="grid flex-1 text-start text-sm leading-tight">
                            <flux:heading class="truncate">{{ $user->name }}</flux:heading>
                            <flux:text class="truncate">{{ $user->email }}</flux:text>
                        </div>
                    </div>
                    <flux:menu.separator />
                    <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>{{ __('My account') }}</flux:menu.item>
                    <flux:menu.separator />
                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('palette')
            <livewire:command-palette />
        @endpersist

        @persist('toast')
            <flux:toast.group>
                <flux:toast position="top right" />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
