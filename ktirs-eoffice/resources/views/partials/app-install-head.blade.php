{{-- The e-Office as an installable app: manifest, icons and the service worker's address (registered by resources/js/install-app.js) --}}
<link rel="manifest" href="{{ route('app.manifest') }}">
<meta name="theme-color" content="#0f3d2b">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="e-Office">
<meta name="application-name" content="e-Office">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
<meta name="eoffice-service-worker" content="{{ asset('sw.js') }}">
