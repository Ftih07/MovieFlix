{{-- $proposal: AgentProposal --}}
@if ($changes = \App\Services\Agent\ProposalEdit::changes($proposal))
    <div class="agen-diubah">
        <p class="agen-redup">Diubah admin dari usulan AI:</p>
        <ul class="agen-ubahan">
            @foreach ($changes as $change)
                <li>{{ $change }}</li>
            @endforeach
        </ul>
    </div>
@endif
