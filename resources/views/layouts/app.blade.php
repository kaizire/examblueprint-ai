<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Workspace') · ExamBlueprint AI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="{{ route('dashboard') }}">
            <span class="brand-mark"><i class="bi bi-journal-check"></i></span>
            <span class="brand-name">exam<span>blueprint</span><small>AI WORKSPACE</small></span>
        </a>
        <div class="side-label">WORKSPACE</div>
        <nav class="side-nav">
            <a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><i class="bi bi-grid-1x2"></i>Overview</a>
            <a class="{{ request()->routeIs('analyzer*','reports.*') ? 'active' : '' }}" href="{{ route('analyzer') }}"><i class="bi bi-radar"></i>Exam analyzer <span class="nav-new">AI</span></a>
            <a class="{{ request()->routeIs('generator*','exams.*') ? 'active' : '' }}" href="{{ route('generator') }}"><i class="bi bi-magic"></i>Exam generator <span class="nav-new">AI</span></a>
            <a class="{{ request()->routeIs('blueprints*') ? 'active' : '' }}" href="{{ route('blueprints') }}"><i class="bi bi-diagram-3"></i>Blueprints</a>
            <a class="{{ request()->routeIs('subjects*') ? 'active' : '' }}" href="{{ route('subjects') }}"><i class="bi bi-book"></i>My subjects</a>
            <a class="{{ request()->routeIs('history') ? 'active' : '' }}" href="{{ route('history') }}"><i class="bi bi-clock-history"></i>Exam history</a>
            @if(auth()->user()->role === 'admin')<a class="{{ request()->routeIs('admin.*') ? 'active' : '' }}" href="{{ route('admin.index') }}"><i class="bi bi-gear"></i>Administration</a>@endif
        </nav>
        <div class="sidebar-help">
            <div class="help-icon"><i class="bi bi-lightbulb"></i></div>
            <strong>Teacher review matters</strong>
            <p>AI insights are a starting point. Review every question before sharing.</p>
        </div>
        <div class="side-user">
            <span class="avatar">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
            <span class="user-meta"><strong>{{ auth()->user()->name }}</strong><small>Teacher workspace</small></span>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="icon-button" aria-label="Sign out" title="Sign out"><i class="bi bi-box-arrow-right"></i></button></form>
        </div>
    </aside>
    <main class="main-panel">
        <header class="topbar">
            <button class="mobile-menu icon-button" id="menuToggle" aria-label="Toggle navigation"><i class="bi bi-list"></i></button>
            @unless(View::hasSection('hide-crumb'))<div class="breadcrumb-text">Workspace <i class="bi bi-chevron-right"></i> <strong>@yield('crumb', 'Overview')</strong></div>@endunless
            <div class="topbar-right"><span class="today">{{ now()->format('D, M j') }}</span><span class="avatar avatar-small">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span></div>
        </header>
        <section class="page-content">
            @if(session('success'))<div class="alert alert-success app-alert"><i class="bi bi-check-circle"></i>{{ session('success') }}</div>@endif
            @if($errors->any())<div class="alert alert-danger app-alert"><i class="bi bi-exclamation-circle"></i><div>@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div></div>@endif
            @yield('content')
        </section>
    </main>
</div>
<div class="mobile-scrim" id="mobileScrim"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script src="{{ asset('js/app.js') }}"></script>
@stack('scripts')
</body>
</html>
