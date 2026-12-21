<!doctype html>
<html lang="en">
<meta charset="utf-8">
<title>Balkan Fantasy</title>
<p>Return to Balkan Fantasy to finish signing in.</p>
<script nonce="{{ $nonce }}">
    const posted = {{ Illuminate\Support\Js::from($posted) }};
    const response = new URLSearchParams(posted ?? location.hash.slice(1));
    history.replaceState(null, '', location.pathname);
    const state = response.get('state') || '';
    const target = state.split('|')[1];
    // Apple requires a registered HTTPS return URL, including for local Expo.
    const local = /^http:\/\/(localhost|127\.0\.0\.1):(8000|8081|8082)$/.test(target);
    const result = {
        type: 'balkan-apple-login',
        state,
        token: response.get('id_token'),
        name: response.get('name'),
        error: response.get('error'),
    };
    // The login page closes this window after receiving the result. Allow
    // time for delivery before closing a detached or abandoned popup.
    setTimeout(() => window.close(), 2000);
    if (target === location.origin && typeof BroadcastChannel !== 'undefined') {
        try {
            const channel = new BroadcastChannel('balkan-apple-login:' + state);
            channel.postMessage(result);
            channel.close();
        } catch { /* Continue with the direct message if storage is restricted. */ }
    }
    if (window.opener && (target === location.origin || local)) {
        window.opener.postMessage(result, target);
    }
</script>
</html>
