@php
    $apiReadOnlyMessages = \ApiReadOnly\Messages::get();
    $apiReadOnlyValue = isset($token) && $token instanceof \BookStack\Api\ApiToken
        ? \ApiReadOnly\TokenRestrictions::isReadOnly($token) : false;
@endphp
<div class="grid half gap-xl v-center">
    <div>
        <label class="setting-list-label" for="api-readonly-field">{{ $apiReadOnlyMessages['label'] }}</label>
        <p class="small">{{ $apiReadOnlyMessages['description'] }}</p>
    </div>
    <div class="text-right">
        <input type="hidden" name="api_readonly" value="0">
        <input type="checkbox" id="api-readonly-field" name="api_readonly" value="1" @checked(old('api_readonly', $apiReadOnlyValue ? '1' : '0') === '1')>
        @if($errors->has('api_readonly'))
            <p class="text-neg small">{{ $errors->first('api_readonly') }}</p>
        @endif
    </div>
</div>
