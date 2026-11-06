<meta name="csrf-token" content="{{ csrf_token() }}">
@include('layouts.partials.favicon')
<style>
    html[data-theme="light"], html[data-theme="light"] body { background: #F6F7ED; color: #001F3F; }
    html[data-theme="dark"], html[data-theme="dark"] body { background: #001F3F; color: #F6F7ED; }
</style>
@vite(['resources/css/app.css', 'resources/js/app.js'])
