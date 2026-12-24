{* Forwards the customer to the control panel with a 60-second signed login link. The link
   comes from the API; it is still checked to be HTTPS before it is used. *}
<div class="dnsm" id="dns-manager">
<style>{$ui_css nofilter}</style>
    <h2>Opening your DNS control panel</h2>
    <p role="status">You are signed in automatically.</p>
    {* FIX-H8: only an https:// address becomes a link, never javascript: or another scheme. *}
    {if $redirect_url|substr:0:8 == 'https://'}
        <p><a class="btn btn-primary" href="{$redirect_url|escape}" rel="noreferrer">Continue</a></p>
    {/if}
</div>

<script>
(function () {
    // SEC: only navigate to HTTPS URLs — SSO tokens are always served over HTTPS.
    var url = {$redirect_url|json_encode nofilter};
    if (typeof url === 'string' && /^https:\/\//.test(url)) {
        window.location.href = url;
    }
}());
</script>
