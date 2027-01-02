@use('Illuminate\Support\Number')

{{-- This page is cached by the CDN: it can't depend on the session or the database, only on how the installation is configured. --}}
@php
    $container = 'mx-auto w-full max-w-370 px-5 sm:px-8 lg:px-12 xl:px-15';
    $columns = 'grid gap-x-24 gap-y-10 lg:grid-cols-[minmax(0,4fr)_minmax(0,7fr)]';
    $sectionHeading = 'text-[clamp(2rem,4.4vw,4rem)] leading-[1.05] font-medium tracking-[-0.03em] text-balance';
    $format = fn (int $amount): string => Number::currency($amount, in: 'BRL', locale: app()->getLocale(), precision: 0);

    // Monthly estimates, in reais. Nothing can be raised until support by PIX opens.
    $raised = 0;
    $costs = [
        ['key' => 'hosting', 'amount' => 30, 'color' => 'bg-blue-700 dark:bg-blue-500', 'title' => __('Server, database and domain'), 'description' => __('Billed in dollars. The estimate already leaves room for the exchange rate.')],
        ['key' => 'whatsapp', 'amount' => 105, 'color' => 'bg-blue-300', 'title' => __('WhatsApp notices'), 'description' => __('About 3,000 messages a month, adding up all houses.')],
        ['key' => 'fees', 'amount' => 15, 'color' => 'bg-zinc-400', 'title' => __('PIX fees and unforeseen costs'), 'description' => __('What is left over stays in the balance for the next month.')],
    ];
    $goal = array_sum(array_column($costs, 'amount'));

    $promises = [
        ['title' => __('No feature depends on support.'), 'description' => __('Those who support and those who do not use the same llumo, with the same message quota.')],
        ['title' => __('llumo shows no ads.'), 'description' => __('Whoever wishes can have their name in the thanks. There is no advertising on this page or inside the system.')],
        ['title' => __('Nobody is charged.'), 'description' => __('If the house cannot help, nothing changes for it.')],
    ];
@endphp

<x-site.layout
    :title="__('Support llumo: goal and costs')"
    :description="__('llumo is free for Spiritist centers. See how much it costs to keep it running and where each real goes.')"
    url="https://llumo.app.br/apoie"
>
    <section class="dark bg-blue-700 text-white">
        <x-site.header />

        <div class="{{ $container }} grid items-center gap-x-16 gap-y-12 pt-8 pb-14 lg:grid-cols-[minmax(0,13fr)_minmax(0,11fr)] lg:pt-14 lg:pb-22">
            <div>
                <h1 class="motion-safe:animate-hero-enter text-[clamp(2.375rem,5.1vw,4.625rem)] leading-[1.02] font-medium tracking-[-0.035em] text-balance">
                    {{ __('Keep llumo lit') }}
                    <span class="block text-blue-200">{{ __('for every house.') }}</span>
                </h1>

                <p class="motion-safe:animate-hero-enter motion-safe:[animation-delay:120ms] mt-7 max-w-140 text-[clamp(1.0625rem,1.4vw,1.25rem)] leading-normal text-pretty">
                    {{ __('llumo is free for Spiritist centers. The support of those who can give pays for the server and will pay for the WhatsApp notices to assisted persons.') }}
                </p>

                <div class="motion-safe:animate-hero-enter motion-safe:[animation-delay:240ms] mt-9 flex flex-wrap items-center gap-x-5 gap-y-3">
                    <flux:button variant="primary" href="#custos" class="h-11! px-5! [--color-accent-foreground:var(--color-blue-700)] [--color-accent:var(--color-white)]" data-test="support-see-costs">{{ __('See the costs') }}</flux:button>
                    <p class="font-medium">{{ __('Support by PIX opens soon.') }}</p>
                </div>
            </div>

            <div class="flex flex-col items-center gap-5 text-center">
                <x-site.support-meter :raised="$raised" :goal="$goal" class="h-auto w-full max-w-135" />
                <p class="text-lg/7">{{ __(':amount to go to reach this month\'s goal.', ['amount' => $format($goal - $raised)]) }}</p>
            </div>
        </div>
    </section>

    <section id="custos" class="{{ $container }} {{ $columns }} py-16 lg:py-30">
        <div>
            <h2 class="{{ $sectionHeading }}">{{ __('What the :goal pays for', ['goal' => $format($goal)]) }}</h2>
            <p class="mt-5 max-w-110 text-lg/7 text-pretty text-zinc-500 dark:text-white/70">{{ __('The server comes first. The WhatsApp notices start when the support covers the messages, with the same quota for each house.') }}</p>
        </div>

        <div>
            <div aria-hidden="true" class="flex h-14 gap-1">
                @foreach ($costs as $cost)
                    <span style="flex-grow: {{ $cost['amount'] }}" class="basis-0 rounded-lg {{ $cost['color'] }}"></span>
                @endforeach
            </div>

            <dl class="mt-3 text-xl/7 tabular-nums">
                @foreach ($costs as $cost)
                    <div class="flex gap-3.5 border-b border-zinc-200 py-5 dark:border-white/10" data-test="support-cost-{{ $cost['key'] }}">
                        <span aria-hidden="true" class="mt-2 size-3 shrink-0 rounded-full {{ $cost['color'] }}"></span>
                        <dt class="grow font-medium">
                            {{ $cost['title'] }}
                            <span class="mt-1 block max-w-120 text-base font-normal text-pretty text-zinc-500 dark:text-white/70">{{ $cost['description'] }}</span>
                        </dt>
                        <dd class="font-medium whitespace-nowrap">{{ $format($cost['amount']) }}</dd>
                    </div>
                @endforeach

                <div class="flex justify-between gap-4 pt-5 font-semibold" data-test="support-goal">
                    <dt>{{ __('Goal per month') }}</dt>
                    <dd class="whitespace-nowrap">{{ $format($goal) }}</dd>
                </div>
            </dl>

            <p class="mt-5 text-sm leading-5.5 text-zinc-500 dark:text-white/70">{{ __('Estimated amounts. Development is voluntary and is not part of the bill.') }}</p>
        </div>
    </section>

    <section class="bg-zinc-50 dark:bg-zinc-900">
        <div class="{{ $container }} {{ $columns }} py-14 lg:py-26">
            <h2 class="{{ $sectionHeading }}">{{ __('Who receives the support') }}</h2>

            <div>
                <p class="max-w-160 text-[clamp(1.25rem,2vw,1.625rem)] leading-[1.45] tracking-[-0.01em] text-pretty">{{ __('llumo is created and maintained by the developer in charge, as a volunteer. The support goes to their account and is used to pay the costs of llumo. Every month, this page shows how much came in and how much was spent.') }}</p>
                <flux:button href="https://github.com/sponsors/guilhermepolicarpo" icon="heart" icon:variant="outline" class="mt-7 h-11! px-5! [&_[data-flux-icon]]:text-accent-content" data-test="support-github-sponsors">{{ __('Support on GitHub Sponsors') }}</flux:button>
                <p class="mt-5 text-sm leading-5.5 text-pretty text-zinc-500 dark:text-white/70">{{ __('Today, the developer pays all the expenses of the project.') }}</p>
            </div>
        </div>
    </section>

    <div class="dark bg-zinc-950 text-white">
        <section class="{{ $container }} {{ $columns }} pt-16 lg:pt-30">
            <div>
                <h2 class="{{ $sectionHeading }}">{{ __('What support does not change') }}</h2>
                <p class="mt-5 max-w-110 text-lg/7 text-pretty text-white/70">{{ __('Support is a voluntary donation, with nothing in return.') }}</p>
            </div>

            <ul class="flex flex-col gap-10">
                @foreach ($promises as $promise)
                    <li>
                        <h3 class="text-[clamp(1.375rem,2.2vw,1.875rem)] leading-tight font-medium tracking-[-0.015em]">{{ $promise['title'] }}</h3>
                        <p class="mt-2.5 max-w-170 leading-6.5 text-pretty text-white/70">{{ $promise['description'] }}</p>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="{{ $container }} {{ $columns }} pt-18 pb-16 lg:pt-34 lg:pb-30">
            <div>
                <h2 class="{{ $sectionHeading }}">{{ __('Open accounts') }}</h2>
                <p class="mt-5 max-w-110 text-lg/7 text-pretty text-white/70">{{ __('How much came in, how much went out and how much is left, month by month.') }}</p>
            </div>

            <p class="self-start border-t border-white/30 pt-6 text-xl/7.5 text-pretty">{{ __('The first month appears here as soon as the first support arrives.') }}</p>
        </section>
    </div>
</x-site.layout>
