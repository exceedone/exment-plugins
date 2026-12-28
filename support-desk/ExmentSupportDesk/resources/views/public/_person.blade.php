{{-- who asks: $companyRequired, $full (the address too) --}}
@php($req = $T('v_public_request.required'))
<div class="grid2">
    <div><label class="f" for="company">{{ $T('portal.company') }}@if($companyRequired)<span class="req" id="company-req">{{ $req }}</span>@endif</label><input type="text" id="company" name="company" value="{{ old('company', $prefill['company'] ?? '') }}" maxlength="200" autocomplete="organization"></div>
    <div><label class="f" for="department">{{ $T('portal.department') }}</label><input type="text" id="department" name="department" value="{{ old('department') }}" maxlength="100"></div>
</div>
<div class="grid2" style="margin-top:18px">
    <div><label class="f" for="person">{{ $T('portal.person') }}<span class="req">{{ $req }}</span></label><input type="text" id="person" name="person" value="{{ old('person', $prefill['person'] ?? '') }}" maxlength="100" autocomplete="name" required></div>
    <div><label class="f" for="email">{{ $T('portal.email') }}<span class="req">{{ $req }}</span></label><input type="email" id="email" name="email" value="{{ old('email', $prefill['email'] ?? '') }}" maxlength="200" autocomplete="email" required>@if($Its::setting('company_mail_only', '0') === '1')<p class="sub" style="margin:6px 0 0">{{ $T('guard.company_mail_hint') }}</p>@endif</div>
</div>
<div class="grid2" style="margin-top:18px">
    <div><label class="f" for="tel">{{ $T('portal.tel') }}</label><input type="text" inputmode="tel" id="tel" name="tel" value="{{ old('tel') }}" maxlength="30" autocomplete="tel"></div>
    @if($full)<div><label class="f" for="zip">{{ $T('portal.zip') }}</label><input type="text" id="zip" name="zip" value="{{ old('zip') }}" maxlength="10" autocomplete="postal-code"></div>@endif
</div>
@if($full)<label class="f" for="address">{{ $T('portal.address') }}</label><input type="text" id="address" name="address" value="{{ old('address') }}" maxlength="300" autocomplete="street-address">@endif
