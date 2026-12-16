{{-- An app layout made for a Blade component (as Breeze makes): it prints $slot. --}}
<!DOCTYPE html>
<html>
<head><title>{{ $title ?? 'App' }}</title></head>
<body>
    <nav>Component menu</nav>
    <main>{{ $slot }}</main>
</body>
</html>
