<x-filament-panels::page>
    @php
        $school = $this->getRecord();
        $hasFront = filled($school->certificate_template_front_path);
        $automatic = $school->partner_since && !$hasFront;
        $previewSides = $school->certificate_template_back_path ? ['front' => 'Frente', 'back' => 'Verso'] : ['front' => 'Frente'];
    @endphp
    <div wire:key="certificate-{{ $revision }}" class="grid gap-6" x-data="{ editing: @js(!$ready && !$automatic && $canCustomize) }"
        @certificate-saved.window="editing = false">
        <x-filament::section>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div class="flex min-w-0 flex-1 basis-80 items-start gap-3">
                    @if($ready)
                        <x-heroicon-o-check-circle class="size-7 shrink-0 text-success-600 dark:text-success-400" aria-hidden="true"/>
                    @else
                        <x-heroicon-o-academic-cap class="size-7 shrink-0 text-primary-600 dark:text-primary-400" aria-hidden="true"/>
                    @endif
                    <div class="space-y-1">
                        <h2 class="font-semibold" role="status">{{ $ready ? 'Modelo pronto para uso' : ($automatic ? 'Certificado dos cursos do catálogo' : 'Complete o modelo da escola') }}</h2>
                        <p class="text-sm text-(--admin-muted)">
                            @if($ready)
                                Seus cursos já podem usar este modelo. Só personalize se quiser mudar as próximas emissões.
                            @elseif($automatic)
                                Se o curso do catálogo tiver um modelo disponível, sua escola o receberá ao adicionar ou publicar o curso. Você também pode usar um modelo próprio.
                            @elseif($hasFront)
                                Posicione os dados que faltam e salve para concluir.
                            @else
                                Comece pela imagem da frente. Depois de salvar, escolha onde os dados vão aparecer.
                            @endif
                        </p>
                    </div>
                </div>
                @if($canCustomize && ($ready || $automatic))
                    <x-filament::button type="button" x-show="!editing" x-on:click="editing = true" icon="heroicon-o-pencil-square">
                        {{ $ready ? 'Personalizar modelo' : 'Criar modelo próprio' }}
                    </x-filament::button>
                @endif
            </div>
            @if(!$canCustomize)
                <p class="mt-3 text-sm text-(--admin-muted)">{{ $school->partner_since ? 'A personalização de imagens está indisponível no momento.' : 'Configure o armazenamento da escola para personalizar o certificado.' }}</p>
            @endif
            @if($ready)
                <div x-show="!editing" class="mt-6 border-t border-(--admin-border) pt-5">
                    <div @class(['mx-auto grid gap-4', 'md:grid-cols-2' => count($previewSides) === 2, 'max-w-2xl' => count($previewSides) === 1])>
                        @foreach($previewSides as $side => $label)
                            @php($preview = route('preview.school-certificate.test', [$school, $side, 'v' => $revision]))
                            <a href="{{ $preview }}" target="_blank" rel="noopener" class="group grid content-start gap-2" x-data="{ failed: false }">
                                <img src="{{ $preview }}" alt="Exemplo de certificado · {{ $label }}" x-show="!failed" x-on:error="failed = true"
                                    class="w-full rounded-xl border border-(--admin-border) shadow-sm group-hover:border-(--admin-primary)">
                                <span x-cloak x-show="failed" class="rounded-xl bg-(--admin-background) p-6 text-sm">Não foi possível carregar a prévia. Tente abri-la em outra aba.</span>
                                <span class="flex items-center justify-between gap-2 text-sm font-medium">
                                    {{ $label }}
                                    <span class="inline-flex items-center gap-1 text-primary-700 dark:text-primary-400">Abrir prévia salva <x-heroicon-m-arrow-top-right-on-square class="size-4" aria-hidden="true"/></span>
                                </span>
                            </a>
                        @endforeach
                    </div>
                    <p class="mt-4 text-center text-sm text-(--admin-muted)">Exemplo com dados fictícios. A carga horária é definida em cada plano.</p>
                </div>
            @endif
        </x-filament::section>

        <form wire:submit="save" class="grid gap-5" x-cloak x-show="editing">
            <p class="text-sm text-(--admin-muted)">As mudanças valem para as próximas emissões de todos os cursos da escola. Os certificados já emitidos permanecem iguais.</p>
            {{ $this->form }}
            <div class="flex flex-wrap items-center gap-3">
                <x-filament::button type="submit" wire:loading.attr="disabled">Salvar modelo</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="$this::getUrl(['record' => $school])">Cancelar</x-filament::button>
                @if($this->deleteTemplateAction->isVisible())
                    <div class="ms-auto">{{ $this->deleteTemplateAction }}</div>
                @endif
            </div>
        </form>
    </div>
</x-filament-panels::page>
