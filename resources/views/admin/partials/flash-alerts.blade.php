@if (session('success') && !empty($successClass))
    <div class="{{ $successClass }}" role="status">
        {{ session('success') }}
    </div>
@endif

@if (session('warning') && !empty($warningClass))
    <div class="{{ $warningClass }}" role="alert">
        {{ session('warning') }}
    </div>
@endif

@if ($errors->any() && !empty($errorClass))
    <div class="{{ $errorClass }}" role="alert">
        @if (!empty($errorHeading))
            <strong>{{ $errorHeading }}</strong>
        @endif

        @if (($errorMode ?? 'list') === 'first')
            {{ $errors->first() }}
        @else
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
