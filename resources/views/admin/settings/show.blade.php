@extends('layouts.shell', ['mobileNavActive' => 'settings'])

@section('title', $sectionMeta['title'].' — Settings — SST Ventures OS')

@section('body_class', 'settings-lab-body')

@section('content')
    @php
        $formAlpine = array_merge($alpineSettings, ['dirty' => $errors->any()]);
    @endphp
    <div
        class="settings-lab settings-lab--section [&_input]:font-[inherit] [&_select]:font-[inherit]"
        x-data="{{ \Illuminate\Support\Js::from($formAlpine) }}"
    >
        <div class="settings-lab__bg" aria-hidden="true"></div>

        <div class="admin-page-standard admin-page-stack settings-lab__shell settings-lab__shell--section">
            @include('admin.partials.breadcrumb', [
                'segments' => [
                    ['label' => 'Settings', 'url' => route('admin.settings.index')],
                    ['label' => $sectionMeta['title']],
                ],
            ])

            <header class="settings-lab__hero">
                <p class="settings-lab__eyebrow">{{ $sectionMeta['eyebrow'] }}</p>
                <h1 class="settings-lab__title">{{ $sectionMeta['title'] }}</h1>
                <p class="settings-lab__lede">{{ $sectionMeta['subtitle'] }}</p>
            </header>

            @include('admin.settings.partials._flash')

            <div class="settings-lab__split">
                @include('admin.settings.partials._nav', ['current' => $section])

                <div class="settings-lab__main">
                    <form
                        action="{{ route('admin.settings.update') }}"
                        method="post"
                        class="settings-lab__form"
                        @input="if ($event.target && $event.target.name && $event.target.name !== '_token') dirty = true"
                        @change="dirty = true"
                    >
                        @csrf
                        <input type="hidden" name="section" value="{{ $section }}">

                        <div class="settings-lab__main-frame">
                            @include('admin.settings.sections.'.$section)
                        </div>

                        @include('admin.settings.partials._save_bar')
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
