{{-- Plain-text part of TaskAssigned and TaskCompleted. Unescaped ({!! !!}) on purpose: this isn't HTML. --}}
Hello {!! $user->name !!},

{!! $intro !!}

@foreach ($items as $item)
{!! $item['name'] !!}
@foreach ($item['details'] as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach
@if ($item['description'] !== '')

{!! $item['description'] !!}
@endif

@endforeach
{!! $button !!}: {!! $buttonUrl !!}
