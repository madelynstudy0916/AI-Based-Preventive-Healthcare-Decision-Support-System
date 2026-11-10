@props(['result'])
@if ($result->lifestyleMeasurements() !== [])
    <dl class="assessment-answer-list">@foreach ($result->lifestyleMeasurements() as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach</dl>
@endif
