{{--
    Hands resources/js/echo.js the connection details for this installation's
    WebSocket server, or renders nothing when there is none.

    Kept out of the layout because a multi-line array inside an @json directive
    does not survive Blade's compiler, and out of the bundle because the asset
    build has no environment to read.
--}}
@php($settings = \App\Support\BroadcastingSettings::forBrowser())

@if ($settings !== null)
    <script type="application/json" id="broadcasting-config">@json($settings, JSON_HEX_TAG)</script>
@endif
