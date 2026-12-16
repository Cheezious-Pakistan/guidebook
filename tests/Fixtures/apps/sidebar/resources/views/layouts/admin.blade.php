<!DOCTYPE html>
<html>
<head>
    <title>@yield('title')</title>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;600&amp;display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('admin/css/app.css') }}?v=1">
</head>
<body>
<nav class="sidebar">
    <a href="{{ route('dashboard') }}" class="brand">Shop<span>Admin</span></a>
    <div class="sidebar-nav">

        <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <i class="bi bi-speedometer2"></i> <span>Dashboard</span>
        </a>

        @canany(['view_user', 'view_role'])
            <a href="#people" data-bs-toggle="collapse" class="nav-link collapsed">
                <i class="bi bi-people"></i> <span>People</span>
            </a>
            <div id="people" class="collapse">
                <ul class="nav flex-column">
                    @can('view_user')
                        <li>
                            <a href="{{ route('users.index') }}" class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}">
                                <i class="bi bi-person"></i> <span>Users</span>
                            </a>
                        </li>
                    @endcan
                </ul>
            </div>
        @endcanany

        @can('view_activity_log')
            <a href="{{ route('activity-logs.index') }}" id="logsLink" class="nav-link {{ request()->routeIs('activity-logs.*') ? 'active' : '' }}" title="Activity Logs" data-bs-title="{{ __('Activity Logs') }}" data-tour="logs" aria-current="page">
                <i class="bi bi-clock-history"></i> <span>Activity Logs</span>
            </a>
        @endcan

    </div>
</nav>
<header class="topbar">
    <a href="{{ route('profile.edit') }}" class="dropdown-item">Your profile</a>
</header>
<main class="content-area">
    <div class="container-fluid">
        @yield('content')
    </div>
</main>
</body>
</html>
