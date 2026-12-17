@php
    $apiReadOnlyLinks = [];
    foreach ($user->apiTokens as $apiReadOnlyToken) {
        if (\ApiReadOnly\TokenRestrictions::isReadOnly($apiReadOnlyToken)) {
            $apiReadOnlyLinks[] = $apiReadOnlyToken->getUrl("?context={$context}");
        }
    }
@endphp
@if(count($apiReadOnlyLinks) > 0)
    <script nonce="{{ $cspNonce ?? '' }}">
    (() => {
        const links = @json($apiReadOnlyLinks, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        const label = @json(\ApiReadOnly\Messages::get()['label'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        {!! file_get_contents(\ApiReadOnly\Messages::root() . '/assets/badges.js') !!}
    })();
    </script>
@endif
