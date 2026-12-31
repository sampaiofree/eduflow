<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <img src="{{ route('preview.school-logo', $field->getRecord()) }}" alt="{{ $field->getRecord()->name }}"
        class="h-20 w-full max-w-xs rounded-xl bg-white object-contain p-3">
</x-dynamic-component>
