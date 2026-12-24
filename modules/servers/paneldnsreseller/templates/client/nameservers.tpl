<div class="dnsm" id="dns-manager">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="DNS">
        <ul class="nav nav-tabs">
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}">Service</a></li>
            <li class="nav-item active"><a class="nav-link active" aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">Domains</a></li>
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager">Import</a></li>
        </ul>
    </nav>

    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}

    <p><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">Back to {$zone.name|escape}</a></p>
    <h2>Nameservers of {$zone.name|escape}</h2>
    {if !$zone_live}
        <div class="alert alert-warning">This domain is not live here yet. Do not change its nameservers until it is. If this has not changed by tomorrow, contact support.</div>
    {else}
        <p>The nameservers decide which company answers for your domain. The records you set here work once your domain has these:</p>
        <ul class="dnsm-ns dnsm-mono">{foreach $new_ns as $ns}<li>{$ns|escape}</li>{/foreach}</ul>

        <section class="dnsm-section" aria-labelledby="dnsm-check">
            <h3 id="dnsm-check">Does your domain point here yet?</h3>
            {if $check}
                <div role="status">
                {if $check.state == 'here'}
                    <p><strong>Yes, your domain points here.</strong> Some networks can take up to 48 hours to follow.</p>
                {elseif $check.state == 'partly'}
                    <p><strong>Partly.</strong> Only some of its nameservers are ours. If you have just changed them, look again in a few hours.</p>
                {elseif $check.state == 'elsewhere'}
                    <p><strong>Not yet.</strong> If you have just changed the nameservers, this can take up to 48 hours.</p>
                {else}
                    <p><strong>We could not tell.</strong> We got no answer for this domain. Try again in a few minutes.</p>
                {/if}
                {if $check.seen|@count > 0}<p>We saw: <span class="dnsm-mono">{foreach $check.seen as $ns}{$ns|escape} {/foreach}</span></p>{/if}
                <p class="dnsm-help">Checked {$check.when|escape}.</p>
                </div>
            {/if}
            {if $can_look}
            <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-ns-check#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                <button type="submit" class="btn btn-default">{if $check}Check again{else}Check now{/if}</button>
            </form>
            {else}
                <p>We cannot check this right now.</p>
            {/if}
        </section>

        <section class="dnsm-section" aria-labelledby="dnsm-change">
            <h3 id="dnsm-change">Change the nameservers</h3>
            {if $can && $is_set}
                <p>Your domain is already set to these nameservers. There is nothing to change.</p>
            {else}
                {if $is_empty}
                    <div class="alert alert-warning">This domain has no records here yet. If you change the nameservers now, its website and email stop working. <a class="alert-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=scan&amp;zone={$zone.id|escape}#dns-manager">Copy its records first</a>.</div>
                {else}
                    <p>Do this last. First <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=scan&amp;zone={$zone.id|escape}#dns-manager">copy the records your domain has now</a>, so that its website and email keep working.</p>
                {/if}
                {if $can}
                    <table class="table" role="table" aria-labelledby="dnsm-change">
                        <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">Now</th><th role="columnheader" scope="col">After the change</th></tr></thead>
                        <tbody role="rowgroup"><tr role="row">
                            <td role="cell" data-label="Now" class="dnsm-mono">{foreach $old_ns as $ns}<div>{$ns|escape}</div>{/foreach}</td>
                            <td role="cell" data-label="After the change" class="dnsm-mono">{foreach $new_ns as $ns}<div>{$ns|escape}</div>{/foreach}</td>
                        </tr></tbody>
                    </table>
                    <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-nameservers#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                        <input type="hidden" name="plan" value="{$plan|escape}">
                        <p><strong>Check DNSSEC first.</strong> If your current DNS company has DNSSEC on, turn it off there and remove the DS record of the domain. Then wait a day. Otherwise the domain stops working for many people. We cannot see this for you.</p>
                        <label class="dnsm-check">
                            <input type="checkbox" name="ds_ok" value="1" required>
                            <span>DNSSEC is off at my current DNS company, or was never on.</span>
                        </label>
                        <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-primary">Change the nameservers of {$zone.name|escape}</button></div>
                    </form>
                {else}
                    <p>{$why|escape}</p>
                    <p>To change them yourself, sign in at the company where you bought the domain, open its nameserver settings and replace what is there with the names above. If DNSSEC is on there, turn it off first and wait a day.</p>
                {/if}
            {/if}
        </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
