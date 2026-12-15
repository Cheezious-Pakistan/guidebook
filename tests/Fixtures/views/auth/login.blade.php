<!DOCTYPE html>
<html>
<head><title>Log in</title></head>
<body>
<form method="POST" action="{{ route('login') }}">
    <input name="username">
    <a href="/forgot-password" class="auth-link">Forgot password?</a>
    <button type="submit">Log in</button>
</form>
</body>
</html>
