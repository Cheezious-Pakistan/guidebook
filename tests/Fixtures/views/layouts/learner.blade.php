<!DOCTYPE html>
<html>
<head><meta name="csrf-token" content="{{ csrf_token() }}"><title>@yield('title')</title></head>
<body><nav>Learner menu</nav><main>@yield('content')</main></body>
</html>
