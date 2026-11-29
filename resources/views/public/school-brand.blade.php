@if($showLogo && $school->logo_path)
    <img src="{{ $asset('logo') }}" alt="{{ $school->name }}" class="{{ $logoClass }}" onerror="this.hidden=true;this.nextElementSibling.hidden=false">
    <span hidden class="{{ $nameClass }}">{{ $school->name }}</span>
@else
    <span class="{{ $nameClass }}">{{ $school->name }}</span>
@endif
