<!DOCTYPE html>
<html>
<head><link rel="stylesheet" href="{{ asset('css/admin.css') }}"></head>
<body>
<div class="topbar-full">Brand</div>
<nav class="subnav">
	<div class="container-fluid d-flex">
		<a href="{{ route('regions.index') }}" class="subnav-link {{ request()->routeIs('regions.*') ? 'active' : '' }}">
			<i class="fa-solid fa-globe"></i> {{ __('Regions') }}
		</a>
		<a href="{{ route('screens.index') }}" class="subnav-link {{ request()->routeIs('screens.*') ? 'active' : '' }}">
			<i class="fa-solid fa-tv"></i> {{ __('Screens') }}
		</a>
	</div>
</nav>
<main class="content-full">@yield('page')</main>
</body>
</html>
