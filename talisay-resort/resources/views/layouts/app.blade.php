<!DOCTYPE html>
@php
    $focusPage = request()->routeIs('settings.*');
    $htmlLang = app()->getLocale() === 'en' ? 'en-US' : str_replace('_', '-', app()->getLocale());
@endphp
<html lang="{{ $htmlLang }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}" @class(['focus-page' => $focusPage])>

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Talisay Smart Tourism')</title>

    {{-- Universal Fonts --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Playfair+Display:wght@600;700&display=swap"
        rel="stylesheet" media="print" onload="this.media='all'">

    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}">
    @stack('head-scripts')
    @include('partials.notif-bell-live')
    @include('partials.mdy-date-inputs')
    <script defer src="{{ asset('vendor/alpine/alpine.min.js') }}"></script>
    <style>
        a,
        a:hover {
            text-decoration: none;
        }

        [x-cloak] {
            display: none !important
        }

        html,
        body {
            overscroll-behavior: none;
        }

        img,
        svg,
        picture,
        video,
        a,
        button {
            -webkit-user-drag: none;
            user-drag: none;
        }

        img,
        svg,
        picture,
        video {
            -webkit-user-select: none;
            user-select: none;
        }
    </style>
    <script>
        document.addEventListener('dragstart', function (event) {
            var t = event.target;
            if (!(t instanceof Element)) return;
            if (t.closest('input, textarea, select, [contenteditable="true"]')) return;
            event.preventDefault();
        }, true);
    </script>

    <script>
        try {
            if (localStorage.getItem('talisaySidebar') === 'closed' && !document.documentElement.classList.contains('focus-page')) {
                document.documentElement.classList.add('sidebar-is-closed');
            }
            var theme = localStorage.getItem('talisayTheme') || 'light';
            var dark = theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (dark) document.documentElement.setAttribute('data-theme', 'dark');
        } catch (e) { }
    </script>
    @stack('styles')

    <style>
        :root {
            --brand-ocean-950: #082f49;
            --brand-ocean-900: #0c4a6e;
            --brand-ocean-800: #075985;
            --brand-ocean-700: #0369a1;
            --brand-ocean-600: #0284c7;
            --brand-ocean-500: #0ea5e9;
            --brand-ocean-100: #e0f2fe;
            --brand-ocean-50: #f0f9ff;
            --brand-azure: #0ea5e9;
            --brand-azure-dark: #0284c7;
            --brand-azure-light: #e0f2fe;
            --brand-sand: #f59e0b;
            --brand-sand-light: #fef3c7;
            --brand-surface: #f8fafc;
            --sidebar-width: 268px;
            --sidebar-collapsed-width: 72px;
        }

        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background-color: var(--brand-surface);
            color: #1e293b;
            letter-spacing: -0.01em;
        }

        /* ── Sidebar Styling (Unified Talisay Ocean Palette) ── */
        .sidebar {
            width: var(--sidebar-width);
            height: 100vh;
            max-height: 100vh;
            position: fixed;
            top: 0;
            bottom: 0;
            left: 0;
            display: flex;
            flex-direction: column;
            background: #0c4a6e;
            border-right: 1px solid #083654;
            box-shadow: none;
            transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1), transform 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            z-index: 1040;
            overflow: hidden;
        }

        .sidebar-nav {
            flex: 1 1 auto;
            overflow-y: auto;
            overflow-x: hidden;
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, 0.2) transparent;
        }

        .sidebar-nav::-webkit-scrollbar {
            width: 4px;
        }

        .sidebar-nav::-webkit-scrollbar-track {
            background: transparent;
        }

        .sidebar-nav::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.15);
            border-radius: 9999px;
        }

        .sidebar-nav::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        .sidebar-foot {
            flex-shrink: 0;
            border-top: 1px solid #e6e8ec;
            padding: 8px 0 10px;
        }

        .sidebar.collapsed {
            width: var(--sidebar-collapsed-width);
        }

        .sidebar.collapsed .sidebar-text,
        .sidebar.collapsed .sidebar-header-details,
        .sidebar.collapsed .sidebar-section-title,
        .sidebar.collapsed .sidebar-badge {
            display: none !important;
        }

        .sidebar.collapsed .sidebar-link {
            justify-content: center;
            padding: 9px;
            margin: 3px 8px;
        }

        .sidebar.collapsed .sidebar-link i {
            margin: 0 !important;
            font-size: 1.2rem;
        }

        .sidebar-section-title {
            font-size: 10px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: rgba(224, 242, 254, 0.55);
            padding: 10px 18px 4px;
        }

        .sidebar-link {
            display: flex;
            align-items: center;
            padding: 7px 14px;
            color: rgba(224, 242, 254, 0.85);
            text-decoration: none;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            border-radius: 9px;
            margin: 1.5px 10px;
            font-size: 0.84rem;
            font-weight: 500;
        }

        .sidebar-link i {
            font-size: 1.05rem;
            opacity: 0.9;
            transition: transform 0.2s ease, opacity 0.2s ease;
        }

        .sidebar-link:hover {
            background: rgba(255, 255, 255, 0.1);
            color: #ffffff;
        }

        .sidebar-link:hover i {
            opacity: 1;
            color: #7dd3fc;
        }

        .sidebar-link.active {
            background: rgba(255, 255, 255, 0.18);
            color: #ffffff;
            font-weight: 700;
            border-left: 3px solid #38bdf8;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.15);
        }

        .sidebar-link.active i {
            color: #38bdf8;
            opacity: 1;
        }

        /* ── Main Layout ── */
        .main-content {
            margin-left: var(--sidebar-width);
            transition: margin-left 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            min-height: 100vh;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
        }

        .main-content.expanded {
            margin-left: var(--sidebar-collapsed-width);
        }

        @media (min-width: 769px) {
            html.sidebar-is-closed .sidebar {
                width: var(--sidebar-collapsed-width) !important;
            }

            html.sidebar-is-closed .sidebar .sidebar-text,
            html.sidebar-is-closed .sidebar .sidebar-header-details,
            html.sidebar-is-closed .sidebar .sidebar-section-title,
            html.sidebar-is-closed .sidebar .sidebar-badge {
                display: none !important;
            }

            html.sidebar-is-closed .sidebar .sidebar-link {
                justify-content: center;
                margin: 2px 8px !important;
                padding: 9px !important;
            }

            html.sidebar-is-closed .sidebar .sidebar-link i {
                margin: 0 !important;
            }

            html.sidebar-is-closed .sidebar>.px-4 {
                justify-content: center;
                padding-left: 0 !important;
                padding-right: 0 !important;
            }

            html.sidebar-is-closed .main-content {
                margin-left: var(--sidebar-collapsed-width) !important;
            }
        }

        /* ── Modern Topbar ── */
        .topbar-nav {
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
        }

        /* ── Card & Component Polish ── */
        .stat-card-clean {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 20px;
            box-shadow: none;
            position: relative;
            overflow: hidden;
        }

        .stat-card-clean:hover {
            border-color: #cbd5e1;
        }

        /* ── Modern Tables ── */
        .table-clean {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table-clean thead th {
            background: #f8fafc;
            color: #64748b;
            font-size: 0.72rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 14px 18px;
            border-bottom: 1px solid #e2e8f0;
            white-space: nowrap;
        }

        .table-clean tbody td {
            padding: 14px 18px;
            vertical-align: middle;
            border-bottom: 1px solid #f1f5f9;
            color: #334155;
            font-size: 0.875rem;
            background: #ffffff;
            transition: background-color 0.15s ease;
        }

        .table-clean tbody tr:hover td {
            background: #f0f9ff;
        }

        .table-clean tbody tr:last-child td {
            border-bottom: none;
        }

        /* ── Unified Buttons ── */
        .btn-ocean {
            background: #0284c7;
            color: #ffffff !important;
            font-weight: 600;
            border-radius: 8px;
            padding: 8px 16px;
            font-size: 0.875rem;
            border: 1px solid #0369a1;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background-color 0.15s ease;
            text-decoration: none;
        }

        .btn-ocean:hover {
            background: #0369a1;
            color: #ffffff !important;
        }

        .btn-secondary-clean {
            background: #ffffff;
            color: #475569 !important;
            font-weight: 600;
            border-radius: 12px;
            padding: 8px 16px;
            font-size: 0.875rem;
            border: 1px solid #cbd5e1;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
            transition: all 0.2s ease;
            text-decoration: none;
        }

        .btn-secondary-clean:hover {
            background: #f8fafc;
            border-color: #94a3b8;
            color: #1e293b !important;
        }

        /* ── Form Controls ── */
        .form-control-clean,
        .form-select-clean {
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 8px 14px;
            font-size: 0.875rem;
            color: #1e293b;
            background-color: #ffffff;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .form-control-clean:focus,
        .form-select-clean:focus {
            outline: none;
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15);
        }

        .rounded-3xl {
            border-radius: 12px !important;
        }

        .rounded-2xl {
            border-radius: 8px !important;
        }

        /* ── Modern Chatbot Widget ── */
        .chatbot-bubble {
            position: fixed;
            bottom: 24px;
            right: 24px;
            width: 58px;
            height: 58px;
            border-radius: 50%;
            background: #0c4a6e;
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            z-index: 1050;
            border: none;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.18);
        }

        .chatbot-bubble:hover {
            background: #075985;
        }

        .chatbot-panel {
            position: fixed;
            bottom: 94px;
            right: 24px;
            width: 385px;
            max-width: calc(100vw - 32px);
            height: 530px;
            max-height: calc(100vh - 120px);
            background: #ffffff;
            border-radius: 24px;
            box-shadow: 0 25px 60px rgba(7, 30, 61, 0.3), 0 0 0 1px rgba(0, 0, 0, 0.06);
            z-index: 1050;
            display: flex;
            flex-direction: column;
            overflow: hidden;
            border: 1px solid #e2e8f0;
            opacity: 0;
            transform: translateY(16px) scale(0.95);
            pointer-events: none;
            transition: all 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .chatbot-panel.open {
            opacity: 1;
            transform: translateY(0) scale(1);
            pointer-events: auto;
        }

        .chatbot-header {
            padding: 15px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: #ffffff;
            flex-shrink: 0;
            background: linear-gradient(135deg, #0c4a6e 0%, #075985 60%, #0284c7 100%);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .chatbot-header.role-admin,
        .chatbot-header.role-staff,
        .chatbot-header.role-tourist {
            background: linear-gradient(135deg, #0c4a6e 0%, #075985 60%, #0284c7 100%);
        }

        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 16px;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            gap: 10px;
            scroll-behavior: smooth;
        }

        .chat-msg {
            max-width: 86%;
            padding: 10px 14px;
            border-radius: 16px;
            font-size: 13px;
            line-height: 1.55;
            word-wrap: break-word;
        }

        .chat-msg.bot {
            align-self: flex-start;
            background: #ffffff;
            color: #1e293b;
            border: 1px solid #e2e8f0;
            border-bottom-left-radius: 4px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.03);
        }

        .chat-msg.user {
            align-self: flex-end;
            background: linear-gradient(135deg, #0284c7 0%, #0ea5e9 100%);
            color: #ffffff;
            border-radius: 16px 16px 4px 16px;
            box-shadow: 0 2px 8px rgba(14, 165, 233, 0.28);
            margin-left: auto;
        }

        .chatbot-chips-wrap {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 10px;
        }

        .chatbot-chip-btn {
            background: #f0f9ff;
            color: #0369a1;
            border: 1px solid #bae6fd;
            border-radius: 20px;
            padding: 5px 12px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.15s ease;
            font-family: inherit;
        }

        .chatbot-chip-btn:hover {
            background: #e0f2fe;
            border-color: #7dd3fc;
            transform: translateY(-1px);
        }

        /* ── Responsive Mobile ── */
        @media (max-width: 768px) {
            .sidebar {
                position: fixed;
                transform: translateX(-100%);
            }

            .sidebar.mobile-open {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0 !important;
            }

            .chatbot-panel {
                width: calc(100vw - 32px);
                right: 16px;
                bottom: 84px;
            }
        }
        @media (max-width: 640px) {
            /* QA-26: Prevent Admin page headers from squishing titles on narrow 390px viewports */
            .res-head, .pay-head, .rpt-head, .page-header, .fm-head {
                flex-direction: column !important;
                align-items: flex-start !important;
                gap: 10px !important;
            }
            .res-head > div, .pay-head > div, .rpt-head > div, .page-header > div {
                width: 100%;
                min-width: 0;
            }
            .res-head-actions, .pay-head-actions, .rpt-head-actions {
                width: 100%;
                flex-wrap: wrap;
                justify-content: flex-start !important;
            }
        }
    </style>
    <link rel="stylesheet" href="{{ asset('css/admin-portal.css') }}?v=115">
</head>
@php
    $cbUser = auth()->user();
    $cbRole = $cbUser ? $cbUser->role : 'guest';
    $cbFirstName = $cbUser ? first_name($cbUser->name) : 'Guest';
    $cbModeLabel = match ($cbRole) {
        'admin' => 'Admin Assistant',
        'staff' => 'Staff Assistant',
        'tourist' => 'Tourist Assistant',
        default => 'Resort Assistant',
    };
    $cbModeBg = match ($cbRole) {
        'admin' => 'from-slate-900 to-indigo-800',
        'staff' => 'from-teal-800 to-cyan-800',
        'tourist' => 'from-sky-700 to-cyan-700',
        default => 'from-sky-700 to-sky-600',
    };
    $cbInitialWelcome = match ($cbRole) {
        'admin' => "Hello **{$cbFirstName}**! Admin Assistant ready.\nI can assist with revenue stats, booking overviews, user accounts, and system operations.",
        'staff' => "Hello **{$cbFirstName}**! Staff Assistant ready.\nAsk about today's arrivals, pending bookings, cottage availability, or guest check-ins.",
        'tourist' => "Hello **{$cbFirstName}**! Welcome back to Talisay Beach Resort.\nAsk about your bookings, room rates, GCash payment, or virtual tour.",
        default => "Hello! Welcome to Talisay Beach Resort.\nHow can I help you plan your visit today?",
    };
    $cbDefaultChips = match ($cbRole) {
        'admin' => ["Today's Summary", "Pending Bookings", "Revenue Stats", "User Accounts"],
        'staff' => ["Today's Arrivals", "Check Availability", "Check-Out Today", "Guest Lookup"],
        'tourist' => ["My Bookings", "Room Rates", "GCash Payment", "360° Tour"],
        default => ["Room Rates", "Check Availability", "Directions", "360° Tour"],
    };
@endphp

<body class="antialiased" data-live-interval="5000"
    data-live-pulse="{{ auth()->check() ? route('notifications.pulse') : '' }}"
    data-live-tick="{{ \App\Support\Realtime::stamps()['tick'] }}" x-data="{
    sidebarOpen: localStorage.getItem('talisaySidebar') !== 'closed',
    mobileSidebar: false,
    focusPage: @js($focusPage),
    chatOpen: false,
    chatRole: '{{ $cbRole }}',
    chatModeLabel: '{{ $cbModeLabel }}',
    chatModeBg: '{{ $cbModeBg }}',
    chatChips: {{ \Illuminate\Support\Js::from($cbDefaultChips) }},
    chatMessages: [{ id: 1, type: 'bot', text: {{ \Illuminate\Support\Js::from($cbInitialWelcome) }} }],
    chatInput: '',
    chatTyping: false,
    chatSessionId: (function(){ try { return localStorage.getItem('talisay.staffChat.session') || ('web-' + Date.now()); } catch(e){ return 'web-' + Date.now(); } })(),
    chatConversationId: (function(){ try { const v = localStorage.getItem('talisay.staffChat.conversation'); return v ? Number(v) : null; } catch(e){ return null; } })(),
    chatHistoryOpen: false,
    chatHistoryList: [],
    chatWelcome: {{ \Illuminate\Support\Js::from($cbInitialWelcome) }}
}"
    x-init="$watch('sidebarOpen', value => { try { localStorage.setItem('talisaySidebar', value ? 'open' : 'closed'); } catch (e) {} document.documentElement.classList.toggle('sidebar-is-closed', !value); }); try { localStorage.setItem('talisay.staffChat.session', chatSessionId); } catch(e) {}">

    @if(auth()->check())
        {{-- Sidebar Navigation --}}
        <aside class="sidebar" id="appSidebar"
            :class="{ 'collapsed': !focusPage && !sidebarOpen && window.innerWidth >= 768, 'mobile-open': mobileSidebar }"
            @keydown.escape.window="mobileSidebar = false">

            {{-- Brand Header --}}
            <div class="px-4 py-4 flex items-center gap-3 border-b border-slate-200 flex-shrink-0">
                <div class="relative flex-shrink-0">
                    <img src="{{ asset('images/logo.png') }}" alt="Talisay Beach Resort Logo"
                        class="w-9 h-9 rounded-lg object-cover border border-slate-200">
                </div>
                <div class="sidebar-header-details">
                    <h2 class="text-slate-900 font-bold text-[13px] tracking-tight mb-0 leading-tight whitespace-nowrap">
                        Talisay Beach Resort</h2>
                    <div class="flex items-center gap-1.5 mt-0.5">
                        @if(auth()->user()->isAdmin())
                            <span class="text-[11px] font-medium text-slate-500 block">
                                Admin
                            </span>
                        @else
                            <span class="text-[11px] font-medium text-slate-500 block truncate max-w-[170px]"
                                title="{{ auth()->user()->position ?? 'Staff Portal' }}">
                                {{ auth()->user()->position ?? 'Staff Portal' }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Navigation Menu --}}
            <nav class="sidebar-nav py-2 space-y-0.5">
                @php $authUser = auth()->user(); @endphp

                {{-- MAIN SECTION --}}
                <div class="sidebar-section-title">{{ __('Main') }}</div>

                @if($authUser->isAdmin() || $authUser->isStaff())
                    <a href="{{ route($authUser->isAdmin() ? 'admin.dashboard' : 'staff.dashboard') }}"
                        class="sidebar-link {{ request()->routeIs('*.dashboard') ? 'active' : '' }}">
                        <i class="bi bi-grid-1x2 me-3"></i>
                        <span class="sidebar-text">{{ __('Dashboard') }}</span>
                    </a>
                @endif

                @if($authUser->isAdmin())
                    @php
                        $fmSection = request()->routeIs('maintenance.section') ? request()->route('section') : null;
                        if (in_array($fmSection, ['policies', 'terms', 'downpayment'], true)) {
                            $fmSection = null;
                        }
                        if (request()->routeIs('maintenance.housekeeping')) {
                            $fmSection = 'housekeeping';
                        } elseif (request()->routeIs('tour.manage*')) {
                            $fmSection = 'tour';
                        } elseif (request()->routeIs('gallery.*')) {
                            $fmSection = 'gallery';
                        } elseif (request()->routeIs('accommodations.index')) {
                            $fmSection = 'rooms';
                        } elseif (request()->routeIs('accommodations.cottages')) {
                            $fmSection = 'cottages';
                        } elseif (request()->routeIs('activities.*')) {
                            $fmSection = 'activities';
                        }
                        $fmGroups = [
                            __('Lists') => [
                                'rooms' => [__('Rooms'), 'bi-door-closed', route('accommodations.index')],
                                'cottages' => [__('Cottages'), 'bi-house-door', route('accommodations.cottages')],
                                'activities' => [__('Activities'), 'bi-water', route('activities.manage')],
                                'variants' => [__('Room/Cottage Variants'), 'bi-stars', route('maintenance.section', 'variants')],
                                'amenities' => [__('Amenities'), 'bi-check2-square', route('maintenance.section', 'amenities')],
                            ],
                            __('Bookings') => [
                                'exclusive' => [__('Exclusive booking'), 'bi-gem', route('maintenance.section', 'exclusive')],
                                'payments' => [__('Payments'), 'bi-wallet2', route('maintenance.section', 'payments')],
                                'discounts' => [__('Discounts'), 'bi-tag', route('maintenance.section', 'discounts')],
                                'vat' => [__('VAT / Tax'), 'bi-percent', route('maintenance.section', 'vat')],
                            ],
                            __('Media') => [
                                'tour' => [__('360° Virtual Tour'), 'bi-badge-vr', route('tour.manage')],
                                'gallery' => [__('Resort gallery'), 'bi-images', route('gallery.manage')],
                            ],
                            __('Accounts') => [
                                'accounts' => [__('User accounts'), 'bi-people', route('maintenance.section', 'accounts')],
                            ],
                        ];
                    @endphp
                    <div class="sidebar-drop" x-data="{ fmOpen: {{ $fmSection ? 'true' : 'false' }} }">
                        <button type="button" class="sidebar-link sidebar-drop-toggle {{ $fmSection ? 'active' : '' }}"
                            @click="(!sidebarOpen && window.innerWidth >= 768) ? window.location.href = @js(route('maintenance.section', 'variants')) : fmOpen = !fmOpen"
                            :aria-expanded="fmOpen ? 'true' : 'false'" aria-controls="fmSidebarMenu"
                            title="{{ __('File Maintenance') }}">
                            <i class="bi bi-folder2-open me-3"></i>
                            <span class="sidebar-text">{{ __('File Maintenance') }}</span>
                            <i class="bi bi-chevron-down sidebar-drop-caret sidebar-text" :class="{ 'is-open': fmOpen }"></i>
                        </button>
                        <div class="sidebar-drop-menu" id="fmSidebarMenu" x-show="fmOpen" x-cloak>
                            @foreach($fmGroups as $groupLabel => $items)
                                <div class="sidebar-drop-label">{{ $groupLabel }}</div>
                                @foreach($items as $key => [$label, $icon, $url])
                                    <a href="{{ $url }}" class="sidebar-sublink {{ $fmSection === $key ? 'active' : '' }}">
                                        <i class="bi {{ $icon }}"></i>
                                        <span>{{ $label }}</span>
                                    </a>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                @endif

                @if($authUser->isAdmin() || $authUser->hasModuleAccess('bookings'))
                    <a href="{{ route('bookings.index') }}"
                        class="sidebar-link {{ request()->routeIs('bookings.*') && !request()->routeIs('bookings.checkins') && !request()->routeIs('bookings.calendar') ? 'active' : '' }}">
                        <i class="bi bi-calendar-check me-3"></i>
                        <span class="sidebar-text">{{ __('Bookings') }}</span>
                    </a>
                    <a href="{{ route('bookings.checkins') }}"
                        class="sidebar-link {{ request()->routeIs('bookings.checkins') ? 'active' : '' }}">
                        <i class="bi bi-door-open me-3"></i>
                        <span class="sidebar-text">{{ __('Check-In & Out') }}</span>
                    </a>
                    <a href="{{ route('bookings.calendar') }}"
                        class="sidebar-link {{ request()->routeIs('bookings.calendar') ? 'active' : '' }}">
                        <i class="bi bi-calendar3 me-3"></i>
                        <span class="sidebar-text">{{ __('Booking Calendar') }}</span>
                    </a>
                @endif

                @if($authUser->isAdmin() || $authUser->hasModuleAccess('payments'))
                    <a href="{{ route('payments.index') }}"
                        class="sidebar-link {{ request()->routeIs('payments.*') ? 'active' : '' }}">
                        <i class="bi bi-credit-card me-3"></i>
                        <span class="sidebar-text">{{ __('Payments') }}</span>
                    </a>
                    @php
                        $pendingRefundsBadge = \App\Models\RefundRequest::ready()
                            ? \App\Models\RefundRequest::where('status', \App\Models\RefundRequest::STATUS_PENDING)->count()
                            : 0;
                    @endphp
                    <a href="{{ route('refunds.index') }}"
                        class="sidebar-link {{ request()->routeIs('refunds.*') ? 'active' : '' }}">
                        <i class="bi bi-arrow-counterclockwise me-3"></i>
                        <span class="sidebar-text">{{ __('Refunds') }}</span>
                        @if($pendingRefundsBadge > 0)
                            <span class="ms-auto badge rounded-pill"
                                style="background:#f59e0b;color:#fff;font-size:10px;">{{ $pendingRefundsBadge }}</span>
                        @endif
                    </a>
                @endif

                @if($authUser->isAdmin() || $authUser->hasModuleAccess('reports'))
                    <a href="{{ route('reports.index') }}"
                        class="sidebar-link {{ request()->routeIs('reports.*') ? 'active' : '' }}">
                        <i class="bi bi-bar-chart me-3"></i>
                        <span class="sidebar-text">{{ __('Reports & Analytics') }}</span>
                    </a>
                @endif

                @if($authUser->isAdmin() || $authUser->hasModuleAccess('reviews'))
                    <a href="{{ route('reviews.index') }}"
                        class="sidebar-link {{ request()->routeIs('reviews.*') ? 'active' : '' }}">
                        <i class="bi bi-star me-3"></i>
                        <span class="sidebar-text">{{ __('Reviews & Feedback') }}</span>
                    </a>
                @endif

                <a href="{{ route('admin.notifications.index') }}"
                    class="sidebar-link {{ request()->routeIs('admin.notifications.*') ? 'active' : '' }}">
                    <i class="bi bi-bell me-3"></i>
                    <span class="sidebar-text">{{ __('Notifications') }}</span>
                    @php $sidebarUnreadNotifs = $authUser->unreadNotificationCount(); @endphp
                    @if($sidebarUnreadNotifs > 0)
                        <span
                            class="ms-auto bg-rose-500 text-white text-[10px] font-black px-1.5 py-0.5 rounded-full sidebar-text">{{ $sidebarUnreadNotifs > 99 ? '99+' : $sidebarUnreadNotifs }}</span>
                    @endif
                </a>

                {{-- OPERATIONS SECTION --}}
                @php
                    $canSeeOperations = $authUser->isAdmin() ||
                        $authUser->hasModuleAccess('accommodations') ||
                        $authUser->hasModuleAccess('activities') ||
                        $authUser->hasModuleAccess('tour') ||
                        $authUser->hasModuleAccess('chatbot') ||
                        $authUser->hasModuleAccess('housekeeping');
                    $showRoomsOutsideFm = !$authUser->isAdmin() && $authUser->hasModuleAccess('accommodations');
                    $showActivitiesOutsideFm = !$authUser->isAdmin() && $authUser->hasModuleAccess('activities');
                    $showTourOutsideFm = !$authUser->isAdmin() && $authUser->hasModuleAccess('tour');
                @endphp

                @if($canSeeOperations)
                    <div class="sidebar-section-title">{{ __('Operations') }}</div>

                    @if($showRoomsOutsideFm)
                        <a href="{{ route('accommodations.index') }}"
                            class="sidebar-link {{ request()->routeIs('accommodations.index') ? 'active' : '' }}">
                            <i class="bi bi-door-closed me-3"></i>
                            <span class="sidebar-text">{{ __('Rooms') }}</span>
                        </a>
                        <a href="{{ route('accommodations.cottages') }}"
                            class="sidebar-link {{ request()->routeIs('accommodations.cottages') ? 'active' : '' }}">
                            <i class="bi bi-house-door me-3"></i>
                            <span class="sidebar-text">{{ __('Cottages') }}</span>
                        </a>
                    @endif

                    @if($showActivitiesOutsideFm)
                        <a href="{{ route('activities.manage') }}"
                            class="sidebar-link {{ request()->routeIs('activities.*') ? 'active' : '' }}">
                            <i class="bi bi-water me-3"></i>
                            <span class="sidebar-text">{{ __('Activities') }}</span>
                        </a>
                    @endif

                    @if($showTourOutsideFm)
                        <a href="{{ route('tour.manage') }}"
                            class="sidebar-link {{ request()->routeIs('tour.manage*') ? 'active' : '' }}">
                            <i class="bi bi-badge-vr me-3"></i>
                            <span class="sidebar-text">{{ __('360° Virtual Tour') }}</span>
                        </a>
                    @endif

                    @if($authUser->isAdmin() || $authUser->hasModuleAccess('chatbot'))
                        <a href="{{ route('chatbot.index') }}"
                            class="sidebar-link {{ request()->routeIs('chatbot.*') ? 'active' : '' }}">
                            <i class="bi bi-robot me-3"></i>
                            <span class="sidebar-text">{{ __('Bobords') }}</span>
                        </a>
                    @endif

                    @if($authUser->isAdmin() || $authUser->hasModuleAccess('housekeeping'))
                        <a href="{{ route('housekeeping.index') }}"
                            class="sidebar-link {{ request()->routeIs('housekeeping.*') ? 'active' : '' }}">
                            <i class="bi bi-brush me-3"></i>
                            <span class="sidebar-text">{{ __('Housekeeping') }}</span>
                        </a>
                    @endif
                @endif

                {{-- ADMIN STAFF & ROLE MANAGEMENT --}}
                @if($authUser->isAdmin())
                    <a href="{{ route('tasks.staff') }}"
                        class="sidebar-link {{ request()->routeIs('tasks.staff*') ? 'active' : '' }}">
                        <i class="bi bi-people me-3"></i>
                        <span class="sidebar-text">{{ __('Staff Role Management') }}</span>
                    </a>

                    @php
                        $utilityTabs = \App\Http\Controllers\WebControllers::UTILITY_TABS;
                        $utTab = null;
                        if (request()->routeIs('utilities.index')) {
                            $utTab = in_array(request('tab'), $utilityTabs, true) ? request('tab') : 'resort';
                        } elseif (request()->routeIs('maintenance.section') && in_array(request()->route('section'), ['policies', 'terms'], true)) {
                            $utTab = request()->route('section');
                        }
                        $utItems = [
                            'resort' => [__('Resort profile'), 'bi-building', route('utilities.index', ['tab' => 'resort'])],
                            'property' => [__('Booking rules'), 'bi-calendar-check', route('utilities.index', ['tab' => 'property'])],
                            'downpayment' => [__('Down Payment Policy'), 'bi-wallet2', route('utilities.index', ['tab' => 'downpayment'])],
                            'policies' => [__('Cancellation & Refund Policy'), 'bi-arrow-counterclockwise', route('maintenance.section', 'policies')],
                            'resort_policies' => [__('Stay, House & Privacy Policies'), 'bi-shield-check', route('utilities.index', ['tab' => 'resort_policies'])],
                            'terms' => [__('Terms & Conditions'), 'bi-file-text', route('maintenance.section', 'terms')],
                            'hours' => [__('Hours & capacity'), 'bi-sun', route('utilities.index', ['tab' => 'hours'])],
                            'arrivals' => [__('Arrivals'), 'bi-box-arrow-in-right', route('utilities.index', ['tab' => 'arrivals'])],
                            'holds' => [__('Holds & selling'), 'bi-hourglass', route('utilities.index', ['tab' => 'holds'])],
                        ];
                    @endphp
                    <div class="sidebar-drop" x-data="{ utOpen: {{ $utTab ? 'true' : 'false' }} }">
                        <button type="button" class="sidebar-link sidebar-drop-toggle {{ $utTab ? 'active' : '' }}"
                            @click="(!sidebarOpen && window.innerWidth >= 768) ? window.location.href = @js(route('utilities.index', ['tab' => 'resort'])) : utOpen = !utOpen"
                            :aria-expanded="utOpen ? 'true' : 'false'" aria-controls="utSidebarMenu"
                            title="{{ __('Utilities') }}">
                            <i class="bi bi-tools me-3"></i>
                            <span class="sidebar-text">{{ __('Utilities') }}</span>
                            <i class="bi bi-chevron-down sidebar-drop-caret sidebar-text" :class="{ 'is-open': utOpen }"></i>
                        </button>
                        <div class="sidebar-drop-menu" id="utSidebarMenu" x-show="utOpen" x-cloak>
                            @foreach($utItems as $utKey => [$utLabel, $utIcon, $utUrl])
                                <a href="{{ $utUrl }}" class="sidebar-sublink {{ $utTab === $utKey ? 'active' : '' }}">
                                    <i class="bi {{ $utIcon }}"></i>
                                    <span>{{ $utLabel }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

            </nav>
            @if($authUser->isAdmin())
                <div class="sidebar-foot">
                    <a href="{{ route('settings.index') }}"
                        class="sidebar-link {{ request()->routeIs('settings.*') ? 'active' : '' }}">
                        <i class="bi bi-gear me-3"></i>
                        <span class="sidebar-text">{{ __('Settings') }}</span>
                    </a>
                </div>
            @endif
        </aside>

        {{-- Mobile Sidebar Backdrop --}}
        <div x-show="mobileSidebar" x-cloak @click="mobileSidebar = false"
            class="fixed inset-0 bg-slate-900/50 {{ $focusPage ? '' : 'md:hidden' }}" style="z-index: 1035;"
            aria-hidden="true"></div>

        {{-- Main Content Area --}}
        <div class="main-content" :class="{ 'expanded': !focusPage && !sidebarOpen && window.innerWidth >= 768 }">

            {{-- Topbar Header --}}
            <header class="topbar-nav sticky top-0 z-30 px-4 sm:px-6 py-3 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <button type="button"
                        @click="(focusPage || window.innerWidth < 768) ? mobileSidebar = !mobileSidebar : sidebarOpen = !sidebarOpen"
                        :aria-expanded="((focusPage || window.innerWidth < 768) ? mobileSidebar : sidebarOpen) ? 'true' : 'false'"
                        aria-controls="appSidebar" aria-label="Toggle navigation menu"
                        class="w-9 h-9 rounded-lg flex items-center justify-center text-slate-500 hover:text-slate-900 hover:bg-white border border-transparent hover:border-slate-200 transition">
                        <i class="bi bi-list text-xl" aria-hidden="true"></i>
                    </button>
                    @if(auth()->user()->isAdmin() || auth()->user()->isStaff())
                        <div class="admin-top-search-wrap">
                            <form id="adminGlobalSearchForm" method="GET" action="{{ route('bookings.index') }}"
                                data-search-endpoint="{{ route('admin.global-search') }}"
                                class="admin-top-search flex" autocomplete="off">
                                <i class="bi bi-search" aria-hidden="true"></i>
                                <input id="adminGlobalSearchInput" type="search" name="search"
                                    value="{{ request()->routeIs('bookings.*') ? request('search') : '' }}"
                                    placeholder="{{ __('Search bookings, guests, payments, rooms...') }}"
                                    aria-label="{{ __('Search bookings, guests, payments, or rooms') }}">
                                <span class="ags-kbd">Ctrl K</span>
                            </form>
                            <div id="adminGlobalSearchDropdown" class="admin-top-search-dropdown" hidden role="listbox" aria-label="{{ __('Instant search results') }}"></div>
                        </div>
                    @endif
                    <div class="admin-crumb hidden sm:flex items-center gap-2 text-xs font-semibold text-slate-400">
                        <span class="text-slate-800 font-bold">Talisay Smart Tourism</span>
                        <i class="bi bi-chevron-right text-[10px]"></i>
                        @php
                            $crumbLabels = [
                                'staff-management' => __('Staff Role Management'),
                                'accommodations' => request()->routeIs('accommodations.cottages') ? __('Cottages') : __('Rooms'),
                                'file-maintenance' => __('File Maintenance'),
                                'bookings' => __('Bookings'),
                                'payments' => __('Payments'),
                                'reviews' => __('Reviews & Feedback'),
                                'tour-manage' => __('360° Virtual Tour'),
                                'gallery-manage' => __('Resort gallery'),
                                'activities-manage' => __('Activities'),
                                'reports' => __('Reports & Analytics'),
                                'chatbot' => __('Bobords'),
                                'settings' => __('Settings'),
                            ];
                            $crumbSegment = request()->segment(1) ?? 'Dashboard';
                            $crumbLabel = $crumbLabels[$crumbSegment] ?? ucwords(str_replace('-', ' ', $crumbSegment));
                        @endphp
                        <span class="text-sky-600 font-medium capitalize">{{ $crumbLabel }}</span>
                    </div>
                </div>

                <div class="flex items-center gap-3">

                    {{-- Notification Dropdown --}}
                    @php
                        $bellNotifs = auth()->user()->customNotifications()->latest()->take(10)->get()->map(fn($n) => $n->toBellItem(auth()->user()))->values();
                    @endphp
                    <div class="relative"
                        x-data="notifBell({
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                unread: {{ auth()->user()->unreadNotificationCount() }},
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                latestId: {{ (int) ($bellNotifs->first()['id'] ?? 0) }},
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                items: {{ Js::from($bellNotifs) }},
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                unreadClass: 'notif-item-unread',
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                pulseUrl: {{ Js::from(route('notifications.pulse')) }},
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            })">
                        <button type="button" @click="notifOpen = !notifOpen" :aria-expanded="notifOpen ? 'true' : 'false'"
                            aria-controls="notificationsPanel" aria-label="Notifications"
                            class="w-10 h-10 rounded-xl flex items-center justify-center text-slate-600 hover:text-sky-600 hover:bg-slate-100 transition relative">
                            <i class="bi bi-bell text-lg" aria-hidden="true"></i>
                            <span x-show="unread > 0"
                                class="absolute top-1.5 right-1.5 bg-rose-500 text-white text-[10px] font-black rounded-full w-4 h-4 flex items-center justify-center shadow-sm"
                                x-text="unread"></span>
                        </button>

                        <div x-show="notifOpen" @click.away="notifOpen = false" x-transition id="notificationsPanel"
                            class="absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-2xl shadow-2xl border border-slate-200 z-50 overflow-hidden"
                            x-cloak>
                            <div class="p-3.5 bg-ocean-900 text-white flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <i class="bi bi-bell text-sky-400"></i>
                                    <span
                                        class="font-extrabold text-xs tracking-wider uppercase">{{ __('Notifications') }}</span>
                                    <span x-show="unread > 0"
                                        class="bg-rose-500 text-white text-[10px] font-black px-2 py-0.5 rounded-full"
                                        x-text="unread + ' new'"></span>
                                </div>
                                <button type="button" @click="markAllRead()"
                                    class="text-[11px] text-sky-300 hover:text-white font-semibold transition">
                                    Mark all read
                                </button>
                            </div>

                            <div class="max-h-80 overflow-y-auto divide-y divide-slate-100">
                                <template x-for="item in items" :key="item.id">
                                    <div @click="markSingleRead(item)"
                                        class="p-3.5 flex gap-3 hover:bg-slate-50 transition cursor-pointer"
                                        :class="item.read ? 'bg-white' : ('bg-sky-50/70 ' + unreadClass)">
                                        <div class="w-8 h-8 rounded-xl border flex items-center justify-center flex-shrink-0 text-sm"
                                            :class="toneFor(item.type)">
                                            <i class="bi" :class="iconFor(item.type)"></i>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center justify-between gap-1 mb-0.5">
                                                <p class="text-xs font-bold text-slate-900 truncate mb-0"
                                                    x-text="item.title"></p>
                                                <span x-show="!item.read"
                                                    class="w-2 h-2 rounded-full bg-sky-500 flex-shrink-0"></span>
                                            </div>
                                            <p class="text-xs text-slate-600 mb-1 leading-snug" x-text="item.message"></p>
                                            <span class="text-[10px] text-slate-400 font-medium" x-text="item.time"></span>
                                        </div>
                                    </div>
                                </template>
                                <div x-show="items.length === 0" class="p-8 text-center text-slate-400">
                                    <i class="bi bi-bell-slash text-3xl block mb-2 text-slate-300"></i>
                                    <p class="text-xs font-semibold mb-0">{{ __('No notifications yet') }}</p>
                                </div>
                            </div>
                            <div class="p-2.5 bg-slate-50 border-t border-slate-200 text-center">
                                <a href="{{ route('admin.notifications.index') }}"
                                    class="inline-flex items-center justify-center gap-1.5 w-full py-1.5 rounded-xl text-xs font-bold text-sky-700 hover:bg-sky-50 transition text-decoration-none">
                                    <i class="bi bi-list-ul"></i>
                                    <span>{{ __('View all notifications') }}</span>
                                </a>
                            </div>
                        </div>
                    </div>

                    {{-- User Profile Pill Dropdown --}}
                    <div class="relative" x-data="{ userMenu: false }">
                        <button type="button" @click="userMenu = !userMenu" :aria-expanded="userMenu ? 'true' : 'false'"
                            aria-controls="userMenuPanel" aria-label="Account menu"
                            class="flex items-center gap-2.5 p-1.5 sm:px-3 sm:py-1.5 rounded-xl hover:bg-slate-100 transition border border-transparent hover:border-slate-200">
                            @if(auth()->user()->avatar)
                                <img src="{{ Storage::url(auth()->user()->avatar) }}"
                                    class="w-8 h-8 rounded-lg object-cover border border-slate-200" alt="Avatar">
                            @else
                                <div
                                    class="w-8 h-8 rounded-full bg-sky-600 flex items-center justify-center text-white font-bold text-xs">
                                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                                </div>
                            @endif
                            <div class="hidden sm:block text-left">
                                <div class="text-xs font-bold text-slate-800 leading-tight">{{ auth()->user()->name }}</div>
                                <div class="text-[10px] font-semibold text-slate-400">
                                    @if(auth()->user()->isAdmin())
                                        <span class="text-sky-600 font-bold uppercase">{{ __('Administrator') }}</span>
                                    @elseif(auth()->user()->isStaff())
                                        <span
                                            class="text-sky-600 font-bold">{{ auth()->user()->staff_id ?? __('Staff') }}</span>
                                        • {{ auth()->user()->position ?? __('Resort Staff') }}
                                    @else
                                        <span class="capitalize">{{ auth()->user()->role }}</span>
                                    @endif
                                </div>
                            </div>
                            <i class="bi bi-chevron-down text-[10px] text-slate-400 ms-1"></i>
                        </button>

                        <div x-show="userMenu" @click.away="userMenu = false" x-transition id="userMenuPanel"
                            class="absolute right-0 mt-2 w-52 bg-white rounded-2xl shadow-xl border border-slate-200 z-50 overflow-hidden py-1"
                            x-cloak>
                            <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/50">
                                <p class="text-xs font-bold text-slate-900 mb-0.5">{{ auth()->user()->name }}</p>
                                <p class="text-[11px] text-slate-500 truncate mb-0">{{ auth()->user()->email }}</p>
                            </div>
                            <a href="{{ route('profile.show') }}"
                                class="flex items-center gap-2.5 px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-sky-50 hover:text-sky-700 transition no-underline">
                                <i class="bi bi-person-circle text-slate-400"></i>{{ __('My Profile') }}
                            </a>
                            @if(auth()->user()->isAdmin())
                                <a href="{{ route('settings.index') }}"
                                    class="flex items-center gap-2.5 px-4 py-2.5 text-xs font-semibold text-slate-700 hover:bg-sky-50 hover:text-sky-700 transition no-underline">
                                    <i class="bi bi-gear text-slate-400"></i>{{ __('Settings') }}
                                </a>
                            @endif
                            <div class="border-t border-slate-100 my-1"></div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit"
                                    class="w-full flex items-center gap-2.5 px-4 py-2.5 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition border-0 bg-transparent text-left">
                                    <i class="bi bi-box-arrow-right text-rose-500"></i>{{ __('Sign Out') }}
                                </button>
                            </form>
                        </div>
                    </div>

                </div>
            </header>

            {{-- Main Content Page Injection --}}
            <main class="admin-page flex-1 w-full">

                {{-- Toast Flash Alerts --}}
                @if(session('success'))
                    <div data-flash="success" role="status"
                        class="mb-6 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3.5 rounded-2xl flex items-center justify-between shadow-sm">
                        <div class="flex items-center gap-3">
                            <i class="bi bi-check-circle text-emerald-500 text-lg" aria-hidden="true"></i>
                            <span class="text-sm font-semibold">{{ session('success') }}</span>
                        </div>
                        <button type="button" class="btn-close text-xs" aria-label="Dismiss"
                            onclick="this.closest('[data-flash]').remove()"></button>
                    </div>
                @endif

                @if(session('error'))
                    <div data-flash="error" role="alert"
                        class="mb-6 bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3.5 rounded-2xl flex items-center justify-between shadow-sm">
                        <div class="flex items-center gap-3">
                            <i class="bi bi-exclamation-triangle text-rose-500 text-lg" aria-hidden="true"></i>
                            <span class="text-sm font-semibold">{{ session('error') }}</span>
                        </div>
                        <button type="button" class="btn-close text-xs" aria-label="Dismiss"
                            onclick="this.closest('[data-flash]').remove()"></button>
                    </div>
                @endif

                @yield('content')
            </main>

            {{-- Footer --}}
            <footer
                class="mt-auto py-4 px-6 border-t border-slate-200/80 bg-white text-center sm:flex sm:items-center sm:justify-between text-xs text-slate-400">
                <div>
                    © <span class="font-bold text-slate-700">Talisay Beach Resort</span>. {{ __('Smart Tourism System') }}.
                </div>
                <div class="mt-1 sm:mt-0 font-medium text-slate-400">
                    Baybay City, Leyte, Philippines
                </div>
            </footer>
        </div>

        {{-- Realtime Toast Stack --}}
        <div id="appToastStack"
            class="fixed top-4 right-4 flex flex-col gap-2 w-80 max-w-[calc(100vw-2rem)] pointer-events-none"
            style="z-index: 1060;" aria-live="polite"></div>

        {{-- Floating Chatbot Widget (hidden on Bobords management page to avoid covering the test UI) --}}
        @unless(request()->routeIs('chatbot.*'))
            <button type="button" class="chatbot-bubble" @click="chatOpen = !chatOpen"
                :aria-expanded="chatOpen ? 'true' : 'false'" aria-controls="chatbot-panel" aria-label="Open Bobords"
                title="Open Bobords" id="chatbot-bubble">
                <i class="bi" :class="chatOpen ? 'bi-x-lg text-xl' : 'bi-chat-dots text-2xl'" aria-hidden="true"></i>
            </button>

            <div class="chatbot-panel" :class="{ 'open': chatOpen }" id="chatbot-panel" x-cloak role="dialog"
                aria-label="Bobords">
                {{-- Header (dynamic bg per role) --}}
                <div class="chatbot-header" :class="'role-' + chatRole">
                    <div class="flex items-center gap-2.5">
                        <div
                            class="w-9 h-9 rounded-xl bg-sky-50 border border-sky-100 flex items-center justify-center flex-shrink-0 text-sky-700">
                            <i class="bi bi-robot text-lg"></i>
                        </div>
                        <div>
                            <h4 class="font-bold text-sm mb-0 text-slate-900 tracking-tight">{{ __('Bobords') }}</h4>
                            <span class="text-[10px] font-semibold text-slate-500 inline-block mt-0.5"
                                x-text="chatModeLabel"></span>
                        </div>
                    </div>
                    <div class="flex items-center gap-1">
                        <button @click="chatHistoryOpen = !chatHistoryOpen; if (chatHistoryOpen) loadChatHistory()"
                            type="button"
                            class="text-slate-400 hover:text-slate-700 w-8 h-8 rounded-lg flex items-center justify-center hover:bg-slate-100 transition flex-shrink-0"
                            aria-label="Chat history" title="History">
                            <i class="bi bi-clock-history text-sm"></i>
                        </button>
                        <button @click="startNewChat()" type="button"
                            class="text-slate-400 hover:text-slate-700 w-8 h-8 rounded-lg flex items-center justify-center hover:bg-slate-100 transition flex-shrink-0"
                            aria-label="New chat" title="New chat">
                            <i class="bi bi-plus-lg text-sm"></i>
                        </button>
                        <button @click="chatOpen = false" type="button"
                            class="text-slate-400 hover:text-slate-700 w-8 h-8 rounded-lg flex items-center justify-center hover:bg-slate-100 transition flex-shrink-0"
                            aria-label="Close Chatbot">
                            <i class="bi bi-x-lg text-sm"></i>
                        </button>
                    </div>
                </div>

                <div x-show="chatHistoryOpen" x-cloak
                    class="border-b border-slate-200 bg-slate-50 max-h-40 overflow-y-auto px-3 py-2 text-xs">
                    <template x-if="!chatHistoryList.length">
                        <p class="text-slate-400 mb-0 py-2">No saved chats yet.</p>
                    </template>
                    <template x-for="item in chatHistoryList" :key="item.id">
                        <button type="button"
                            class="w-full text-left py-1.5 px-2 rounded hover:bg-white flex justify-between gap-2"
                            @click="openChatHistory(item.id)">
                            <span class="font-semibold text-slate-700 truncate" x-text="item.title"></span>
                            <span class="text-slate-400 flex-shrink-0" x-text="item.message_count + ' msgs'"></span>
                        </button>
                    </template>
                </div>

                {{-- Messages --}}
                <div class="chat-messages" x-ref="chatBox">
                    <template x-for="msg in chatMessages" :key="msg.id">
                        <div class="chat-msg" :class="msg.type" x-html="formatChatMessage(msg.text)"></div>
                    </template>
                    <div x-show="chatTyping" class="chat-msg bot flex items-center gap-1.5 py-2.5 px-3.5" style="display:none;">
                        <span class="inline-block w-2 h-2 rounded-full bg-slate-400 animate-bounce"></span>
                        <span class="inline-block w-2 h-2 rounded-full bg-slate-400 animate-bounce"
                            style="animation-delay: 0.2s"></span>
                        <span class="inline-block w-2 h-2 rounded-full bg-slate-400 animate-bounce"
                            style="animation-delay: 0.4s"></span>
                    </div>
                </div>

                {{-- Quick Chips + Input --}}
                <div class="p-3 bg-white border-t border-slate-200/90 flex-shrink-0">
                    <div class="chatbot-chips-wrap" x-show="chatChips && chatChips.length > 0">
                        <template x-for="chip in chatChips" :key="chip">
                            <button @click="sendChip(chip)" type="button" class="chatbot-chip-btn" x-text="chip"></button>
                        </template>
                    </div>
                    <div class="flex gap-2 items-center">
                        <input type="text" x-model="chatInput" @keydown.enter.prevent="sendChat()"
                            placeholder="Type your message..."
                            class="flex-1 form-control-clean text-xs rounded-full py-2 px-3.5 border border-slate-300 focus:border-sky-500"
                            id="chat-input" autocomplete="off">
                        <button @click="sendChat()" type="button"
                            class="w-9 h-9 rounded-full bg-sky-600 hover:bg-sky-700 text-white flex items-center justify-center transition flex-shrink-0 shadow-sm"
                            id="chat-send-btn" aria-label="Send Message">
                            <i class="bi bi-send text-xs"></i>
                        </button>
                    </div>
                </div>
            </div>
        @endunless
    @else
        @yield('content')
    @endif

    <script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
    <script>
        (function () {
            var csrfMeta = document.querySelector('meta[name="csrf-token"]');
            window.APP_CSRF_TOKEN = csrfMeta ? csrfMeta.content : '';
        })();

        function showAppToast(title, message, type) {
            var stack = document.getElementById('appToastStack');
            if (!stack) return;
            var palette = {
                success: { wrap: 'bg-emerald-50 border-emerald-200 text-emerald-800', icon: 'bi-check-circle text-emerald-500' },
                info: { wrap: 'bg-sky-50 border-sky-200 text-sky-800', icon: 'bi-calendar-check text-sky-500' },
                error: { wrap: 'bg-rose-50 border-rose-200 text-rose-800', icon: 'bi-exclamation-triangle text-rose-500' }
            };
            var p = palette[type] || palette.info;

            var toast = document.createElement('div');
            toast.setAttribute('role', 'status');
            toast.className = 'pointer-events-auto border px-4 py-3 rounded-2xl flex items-start justify-between gap-3 shadow-sm ' + p.wrap;

            var left = document.createElement('div');
            left.className = 'flex items-start gap-3 min-w-0';
            var icon = document.createElement('i');
            icon.className = 'bi text-lg flex-shrink-0 ' + p.icon;
            icon.setAttribute('aria-hidden', 'true');
            var textWrap = document.createElement('div');
            textWrap.className = 'min-w-0';
            var titleEl = document.createElement('p');
            titleEl.className = 'text-xs font-bold mb-0.5';
            titleEl.textContent = title || '';
            var msgEl = document.createElement('p');
            msgEl.className = 'text-xs mb-0 break-words';
            msgEl.textContent = message || '';
            textWrap.appendChild(titleEl);
            textWrap.appendChild(msgEl);
            left.appendChild(icon);
            left.appendChild(textWrap);

            var close = document.createElement('button');
            close.type = 'button';
            close.className = 'btn-close text-xs flex-shrink-0';
            close.setAttribute('aria-label', 'Dismiss');
            close.addEventListener('click', function () { toast.remove(); });

            toast.appendChild(left);
            toast.appendChild(close);
            stack.appendChild(toast);
            setTimeout(function () { toast.remove(); }, 7000);
        }
        window.showAppToast = showAppToast;

        // Realtime (Pusher, private channels)
        @if(auth()->check() && config('broadcasting.default') === 'pusher')         var pusher = new Pusher('{{ config('broadcasting.connections.pusher.key') }}', { cluster: '{{ config('broadcasting.connections.pusher.options.cluster') }}', wsHost: '{{ config('broadcasting.connections.pusher.options.host') }}', wsPort: {{ config('broadcasting.connections.pusher.options.port') }}, wssPort: {{ config('broadcasting.connections.pusher.options.port') }}, forceTLS: {{ config('broadcasting.connections.pusher.options.scheme') === 'https' ? 'true' : 'false' }}, disableStats: true, enabledTransports: ['ws', 'wss'], authEndpoint: '/broadcasting/auth', auth: { headers: { 'X-CSRF-TOKEN': window.APP_CSRF_TOKEN, 'Accept': 'application/json' } } });
             @if(auth()->user()->isAdmin() || auth()->user()->isStaff())         var staffBookingChannel = pusher.subscribe('private-staff-bookings'); staffBookingChannel.bind('booking.created', function (data) { window.dispatchEvent(new CustomEvent('booking-created', { detail: data })); var who = (data && data.guest_name) ? data.guest_name : 'A guest'; var unit = (data && data.unit_label) ? ' for ' + data.unit_label : ''; var ref = (data && data.reference_no) ? ' (' + data.reference_no + ')' : ''; showAppToast('New booking received', who + ' booked' + unit + ref + '.', 'info'); }); staffBookingChannel.bind('booking.updated', function (data) { window.dispatchEvent(new CustomEvent('booking-updated', { detail: data })); document.dispatchEvent(new CustomEvent('live-refresh-now')); });
                @if(auth()->user()->isAdmin() || auth()->user()->hasModuleAccess('payments'))
                    var adminPaymentChannel = pusher.subscribe('private-admin-payments');
                    adminPaymentChannel.bind('payment.received', function (data) {
                        window.dispatchEvent(new CustomEvent('payment-received', { detail: data }));
                        var ref = (data && data.reference_no) ? data.reference_no : 'a booking';
                        var amt = (data && data.amount != null) ? ('₱' + Number(data.amount).toLocaleString('en-US', { minimumFractionDigits: 2 })) : 'Payment';
                        showAppToast('Payment update', amt + ' for ' + ref + '.', 'success');
                        document.dispatchEvent(new CustomEvent('live-refresh-now'));
                    });
                @endif
            @endif
        @endif

        window.addEventListener('booking-created', function () {
            document.dispatchEvent(new CustomEvent('live-refresh-now'));
        });
        window.addEventListener('booking-updated', function () {
            document.dispatchEvent(new CustomEvent('live-refresh-now'));
        });
        window.addEventListener('payment-received', function () {
            document.dispatchEvent(new CustomEvent('live-refresh-now'));
        });

        // Flash auto-dismiss
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('[data-flash="success"]').forEach(function (el) {
                setTimeout(function () { el.remove(); }, 6000);
            });
        });

        // Submit loading state for forms marked data-loading
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-loading')) return;
            if (e.defaultPrevented) return;
            var btn = form.querySelector('button[type="submit"]');
            if (!btn || btn.disabled) return;
            btn.disabled = true;
            btn.setAttribute('aria-busy', 'true');
            var spinner = document.createElement('span');
            spinner.className = 'spinner-border spinner-border-sm me-2';
            spinner.setAttribute('role', 'status');
            spinner.setAttribute('aria-hidden', 'true');
            btn.insertBefore(spinner, btn.firstChild);
        });

        // Chatbot functionality
        function formatChatMessage(text) {
            if (!text) return '';
            let escaped = text
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;");

            // Bullet points formatting
            escaped = escaped.replace(/^[•\-\*]\s+(.*)$/gm, '<div class="flex items-start gap-1.5 my-0.5"><span class="text-sky-500 font-bold leading-tight">•</span><span>$1</span></div>');

            return escaped
                .replace(/\*\*(.*?)\*\*/g, '<strong class="font-bold text-slate-900">$1</strong>')
                .replace(/\n/g, '<br>');
        }

        function sendChip(text) {
            const alpine = Alpine.$data(document.querySelector('body'));
            if (!alpine) return;
            alpine.chatInput = text;
            sendChat();
        }
        window.sendChip = sendChip;
        window.sendChat = sendChat;

        function startNewChat() {
            const alpine = Alpine.$data(document.querySelector('body'));
            if (!alpine) return;
            alpine.chatConversationId = null;
            alpine.chatHistoryOpen = false;
            alpine.chatMessages = [{ id: Date.now(), type: 'bot', text: alpine.chatWelcome || 'Hello! How can I help?' }];
            try { localStorage.removeItem('talisay.staffChat.conversation'); } catch (e) { }
        }
        window.startNewChat = startNewChat;

        async function loadChatHistory() {
            const alpine = Alpine.$data(document.querySelector('body'));
            if (!alpine) return;
            try {
                const res = await fetch('/api/chatbot/conversations?session_id=' + encodeURIComponent(alpine.chatSessionId || ''), {
                    headers: { 'Accept': 'application/json' }
                });
                const json = await res.json();
                alpine.chatHistoryList = Array.isArray(json.data) ? json.data : [];
            } catch (e) {
                alpine.chatHistoryList = [];
            }
        }
        window.loadChatHistory = loadChatHistory;

        async function openChatHistory(id) {
            const alpine = Alpine.$data(document.querySelector('body'));
            if (!alpine) return;
            try {
                const res = await fetch('/api/chatbot/conversations/' + id + '?session_id=' + encodeURIComponent(alpine.chatSessionId || ''), {
                    headers: { 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const json = await res.json();
                const data = json.data || {};
                alpine.chatConversationId = data.id;
                alpine.chatHistoryOpen = false;
                try { localStorage.setItem('talisay.staffChat.conversation', String(data.id)); } catch (e) { }
                alpine.chatMessages = (data.messages || []).map((m, i) => ({
                    id: m.id || (Date.now() + i),
                    type: m.sender === 'user' ? 'user' : 'bot',
                    text: m.content
                }));
                if (!alpine.chatMessages.length) {
                    alpine.chatMessages = [{ id: Date.now(), type: 'bot', text: alpine.chatWelcome || 'Hello! How can I help?' }];
                }
            } catch (e) { }
        }
        window.openChatHistory = openChatHistory;

        async function sendChat() {
            const bodyEl = document.querySelector('body');
            const alpine = Alpine.$data(bodyEl);
            if (!alpine) return;

            const message = (alpine.chatInput || '').trim();
            if (!message || alpine.chatTyping) return;

            const sessionId = alpine.chatSessionId || ('web-' + Date.now());
            alpine.chatMessages.push({ id: Date.now(), type: 'user', text: message });
            alpine.chatInput = '';
            alpine.chatTyping = true;

            setTimeout(() => {
                const chatBox = document.querySelector('[x-ref="chatBox"]');
                if (chatBox) chatBox.scrollTop = chatBox.scrollHeight;
            }, 50);

            try {
                const csrfToken = window.APP_CSRF_TOKEN || document.querySelector('meta[name="csrf-token"]')?.content || '';
                const history = alpine.chatMessages.map(m => ({
                    role: m.type === 'user' ? 'user' : 'bot',
                    text: m.text
                })).slice(-6);

                const payload = {
                    session_id: sessionId,
                    message: message,
                    history: history
                };
                if (alpine.chatConversationId) payload.conversation_id = alpine.chatConversationId;

                const res = await fetch('/api/chatbot/message', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();

                alpine.chatTyping = false;
                if (data.conversation_id) {
                    alpine.chatConversationId = data.conversation_id;
                    try { localStorage.setItem('talisay.staffChat.conversation', String(data.conversation_id)); } catch (e) { }
                }
                const reply = data.response || data.reply || 'I am not sure about that. Would you like to speak with our staff?';
                alpine.chatMessages.push({ id: Date.now() + 1, type: 'bot', text: reply });
                if (data.chips && Array.isArray(data.chips) && data.chips.length > 0) {
                    alpine.chatChips = data.chips;
                }
            } catch (e) {
                alpine.chatTyping = false;
                alpine.chatMessages.push({ id: Date.now() + 1, type: 'bot', text: 'Sorry, I am having trouble connecting. Please try again.' });
            }

            setTimeout(() => {
                const chatBox = document.querySelector('[x-ref="chatBox"]');
                if (chatBox) chatBox.scrollTop = chatBox.scrollHeight;
            }, 100);
        }
    </script>
    {{-- Bootstrap 5 JS Bundle (needed for modal triggers and popovers) --}}
    <script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
    <script src="{{ asset('js/admin-revision.js') }}?v={{ @filemtime(public_path('js/admin-revision.js')) }}"></script>
    @include('partials.required-stars')
    @include('partials.auto-validate', ['who' => 'other'])
    @include('partials.live-refresh')
    @include('partials.global-auto-search')
    @stack('scripts')
</body>

</html>