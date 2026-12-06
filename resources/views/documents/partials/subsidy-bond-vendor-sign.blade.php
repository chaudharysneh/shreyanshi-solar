<span class="vendor-sign-art">
    @isset($images['stamp'])
        <img class="vendor-stamp" src="{{ $images['stamp'] }}" alt="Company stamp">
    @endisset
    @isset($images['signature'])
        <img class="vendor-signature{{ isset($images['stamp']) ? ' over-stamp' : '' }}" src="{{ $images['signature'] }}" alt="Company signature">
    @endisset
</span>
