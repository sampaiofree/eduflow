@php($school = $this->getOwnerRecord()->school)
<div class="flex flex-wrap gap-4 text-sm">
    <a class="font-semibold text-primary-600 underline dark:text-primary-400" href="{{ route('preview.school-certificate.test', [$school, 'front']) }}" target="_blank" rel="noopener">Prévia do padrão · Frente</a>
    @if($school->certificate_template_back_path)
        <a class="font-semibold text-primary-600 underline dark:text-primary-400" href="{{ route('preview.school-certificate.test', [$school, 'back']) }}" target="_blank" rel="noopener">Prévia do padrão · Verso</a>
    @endif
</div>
