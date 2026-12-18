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
    if (window.opener && (target === location.origin || local)) {
        window.opener.postMessage({
            type: 'balkan-apple-login',
            state,
            token: response.get('id_token'),
            name: response.get('name'),
            error: response.get('error'),
        }, target);
    }
    window.close();
</script>
</html>
