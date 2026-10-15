<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create education article | {{ config('app.name', 'Laravel') }}</title>
    @include('layouts.partials.assets')
</head>
<body>
<main class="article-editor">
    <x-admin-navigation />
    <x-page-header title="Create education article" description="Write for general education only. Do not include diagnoses or personal medical treatment instructions. Article content is displayed as plain text." />
    @include('admin.articles.form', ['article' => null, 'action' => route('admin.articles.store'), 'method' => 'POST'])
</main>
</body>
</html>
