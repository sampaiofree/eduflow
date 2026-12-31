@php($school = $getRecord())
<div class="space-y-2">
    @if($school->supportWhatsapp())
        <p class="text-sm font-semibold">WhatsApp confirmado · +{{ $school->supportWhatsapp() }}</p>
        <p class="text-sm">O número atual continua ativo até a confirmação do novo.</p>
    @else
        <p class="text-sm font-semibold">Confirme o WhatsApp de suporte para atender os alunos.</p>
        <p class="text-sm">O número só ficará público depois que você informar o código recebido pelo WhatsApp.</p>
    @endif
    {{ $this->supportWhatsappAction }}
</div>
