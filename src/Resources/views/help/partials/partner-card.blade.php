{{-- EVE Partner --}}
@php
    $partnerCode = 'MATTFALAHE';
@endphp

@push('head')
<style>
    /* The badge is white and orange on transparent, so it sits on its own
       dark strip rather than on whatever the card behind it is. */
    .ratting-manager-wrapper .partner-card { border-color: rgba(245, 128, 18, 0.45); }
    .ratting-manager-wrapper .partner-strip { background: #0b0f16; border-radius: 8px; padding: 14px 18px; margin-bottom: 16px; }
    .ratting-manager-wrapper .partner-strip img { display: block; max-width: 100%; height: auto; }
    .ratting-manager-wrapper .partner-card h3 i,
    .ratting-manager-wrapper .partner-card p a { color: #f58012; }
    .ratting-manager-wrapper .partner-code { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
    .ratting-manager-wrapper .partner-card .partner-code code { font-size: 1.1rem; letter-spacing: 0.06em; padding: 5px 12px; color: #f58012 !important; user-select: all; }
    .ratting-manager-wrapper .partner-code small { color: #9ca3af; }
</style>
@endpush

<div class="help-card partner-card">
    <div class="partner-strip">
        <img src="{{ \RattingManager\Support\Asset::url('img/eve-partner.png') }}" alt="EVE Online Partner" width="330" height="48">
    </div>
    <h3><i class="fas fa-heart"></i> Support my work</h3>
    <p>I'm an EVE Online Partner. Ratting Manager is free and stays free, but if you want to support my work on it and the other plugins, enter my creator code at checkout when you buy something in the <a href="https://store.eveonline.com/" target="_blank" rel="noopener">EVE Online store</a>. It costs you nothing extra.</p>
    <div class="partner-code">
        <code>{{ $partnerCode }}</code>
        <button type="button" class="btn btn-sm btn-rm-secondary" data-copy="{{ $partnerCode }}">
            <i class="fas fa-copy"></i> Copy
        </button>
        <small>Capitals or not, either works.</small>
    </div>
</div>

@push('javascript')
<script>
$(function() {
    // The clipboard API needs a secure context, so over plain http the code
    // is selected instead and the reader copies it themselves.
    $('.partner-code').on('click', 'button[data-copy]', function() {
        const $btn = $(this);
        const code = String($btn.data('copy'));
        const selectCode = function() {
            const range = document.createRange();
            range.selectNodeContents($btn.siblings('code')[0]);
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
        };
        if (!navigator.clipboard || !window.isSecureContext) {
            selectCode();
            return;
        }
        navigator.clipboard.writeText(code).then(function() {
            $btn.html('<i class="fas fa-check"></i> ' + 'Copied');
        }, selectCode);
    });
});
</script>
@endpush
