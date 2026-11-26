{{--
    Admin dashboard (Admin\DashboardController):
      $statistics  [['label' => …, 'value' => …, 'detail' => optional], …], counted from the database
      $activities  the latest AdminActivity entries (App\Services\ActivityLog::recent())
--}}
@php
    // The management sections. Those with a 'route' exist; the others are
    // planned for later stages and are shown, but not linked, until they exist.
    $quickActions = [
        ['label' => 'Manage vehicles', 'text' => 'Create, edit and remove vehicles, their specifications and photographs.', 'route' => 'admin.vehicles.index'],
        ['label' => 'Manage manufacturers', 'text' => 'Manufacturer details, timelines and manufacturer pages.', 'route' => 'admin.manufacturers.index'],
        ['label' => 'Manage categories', 'text' => 'The collections, their texts and header photographs.', 'route' => 'admin.categories.index'],
        ['label' => 'Manage 3D models', 'text' => 'Register, upload, optimise, preview, approve and publish each vehicle’s 3D model.', 'route' => 'admin.models.index'],
        ['label' => 'Edit homepage content', 'text' => 'Homepage texts, photographs and the featured experience.'],
    ];
@endphp

<x-layouts.admin title="Dashboard">
    <header>
        <p class="tech-label text-red">Admin / Overview</p>
        <h1 class="mt-5 font-display text-6xl font-semibold uppercase leading-[.85] md:text-8xl">Dashboard.</h1>
        <p class="mt-6 text-sm leading-7 text-muted">
            Welcome back, {{ auth()->user()->name }}. Every figure below is counted from the database.
        </p>
    </header>

    {{-- 01 / Statistics --}}
    <section class="mt-16" aria-labelledby="statistics-title">
        <h2 id="statistics-title" class="tech-label flex items-center gap-3 text-muted">
            <span class="text-red">01</span><span class="h-px w-8 bg-border"></span> Collection in numbers
        </h2>
        <dl class="mt-6 grid gap-px border border-border bg-border sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($statistics as $statistic)
                {{-- With 7 or 11 figures in 4 columns, the last one fills the rest of its row. --}}
                <div @class([
                    'flex min-h-40 flex-col justify-between bg-[#101010] p-6',
                    'xl:col-span-2' => $loop->last && $loop->count % 4 === 3,
                ])>
                    <dt class="tech-label text-muted">{{ $statistic['label'] }}</dt>
                    <dd class="mt-6">
                        <span class="font-display text-6xl font-medium leading-none">{{ $statistic['value'] }}</span>
                        @isset($statistic['detail'])
                            <span class="tech-label ml-2 text-white/35">{{ $statistic['detail'] }}</span>
                        @endisset
                    </dd>
                </div>
            @endforeach
        </dl>
    </section>

    <div class="mt-16 grid gap-12 xl:grid-cols-[1.25fr_.75fr]">
        {{-- 02 / Recent activity --}}
        <section aria-labelledby="activity-title">
            <h2 id="activity-title" class="tech-label flex items-center gap-3 text-muted">
                <span class="text-red">02</span><span class="h-px w-8 bg-border"></span> Recent activity
            </h2>

            @if ($activities->isEmpty())
                <div class="admin-panel mt-6 px-8 py-14 text-center">
                    <p class="font-serif text-3xl italic text-white/80">Nothing recorded yet.</p>
                    <p class="mx-auto mt-4 max-w-sm text-xs leading-6 text-muted">
                        Sign-ins and every change made in the Admin Panel will be listed here, newest first.
                    </p>
                </div>
            @else
                <ol class="admin-panel mt-6 divide-y divide-border">
                    @foreach ($activities as $activity)
                        <li class="grid gap-2 px-6 py-5 sm:grid-cols-[1fr_auto] sm:items-baseline">
                            <p class="text-sm leading-6">
                                <span class="text-white">{{ $activity->user?->name ?? 'A deleted account' }}</span>
                                <span class="text-muted">{{ $activity->action }}</span>
                                @if ($activity->subject_label)
                                    <span class="text-muted">{{ $activity->subject_type }}</span>
                                    @if ($activity->subject_url)
                                        <a href="{{ $activity->subject_url }}" class="text-white underline decoration-red underline-offset-4">{{ $activity->subject_label }}</a>
                                    @else
                                        <span class="text-white">{{ $activity->subject_label }}</span>
                                    @endif
                                @endif
                            </p>
                            <time class="tech-label text-white/35" datetime="{{ $activity->created_at->toIso8601String() }}"
                                  title="{{ $activity->created_at->format('j M Y, H:i') }}">
                                {{ $activity->created_at->diffForHumans() }}
                            </time>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        {{-- 03 / Quick actions --}}
        <section aria-labelledby="actions-title">
            <h2 id="actions-title" class="tech-label flex items-center gap-3 text-muted">
                <span class="text-red">03</span><span class="h-px w-8 bg-border"></span> Quick actions
            </h2>
            <ul class="mt-6 grid gap-px border border-border bg-border">
                @foreach ($quickActions as $action)
                    @isset($action['route'])
                        <li class="bg-[#101010] px-6 py-5">
                            <a href="{{ route($action['route']) }}" class="group flex items-baseline justify-between gap-4">
                                <span class="font-display text-2xl uppercase group-hover:text-red">{{ $action['label'] }}</span>
                                <x-icon name="arrow-right" :size="16" class="shrink-0 text-red" />
                            </a>
                            <p class="mt-2 text-xs leading-5 text-muted">{{ $action['text'] }}</p>
                        </li>
                    @else
                        <li class="bg-[#101010] px-6 py-5" aria-disabled="true">
                            <div class="flex items-baseline justify-between gap-4">
                                <span class="font-display text-2xl uppercase text-white/45">{{ $action['label'] }}</span>
                                <span class="tech-label shrink-0 text-white/35">Upcoming</span>
                            </div>
                            <p class="mt-2 text-xs leading-5 text-white/35">{{ $action['text'] }}</p>
                        </li>
                    @endisset
                @endforeach
                <li class="bg-[#101010] px-6 py-5">
                    <a href="{{ route('home') }}" class="group flex items-baseline justify-between gap-4">
                        <span class="font-display text-2xl uppercase group-hover:text-red">View public website</span>
                        <x-icon name="arrow-up-right" :size="16" class="shrink-0 text-red" />
                    </a>
                    <p class="mt-2 text-xs leading-5 text-muted">The exhibition as visitors see it.</p>
                </li>
            </ul>
        </section>
    </div>
</x-layouts.admin>
