{* The service's overview: usage, nameservers and the way into the DNS pages. WHMCS prints
   it as module output, below its own billing details. *}
<div class="dnsm" id="dns-manager">
<style>{$ui_css nofilter}</style>

    <h3>DNS</h3>
    <p>Control where your website and email point.</p>

    {if $paneldns_notice}
        <div class="alert alert-info" role="status" tabindex="-1" data-dnsm-message>{$paneldns_notice|escape}</div>
    {/if}
    {if $paneldns_error}
        <div class="alert alert-danger" role="alert">
            <p>{$paneldns_error|escape}</p>
            <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$serviceid|escape}#dns-manager">Try again</a>
        </div>
    {/if}

    {if $service_suspended}
        {if !$paneldns_notice}<p>{$paneldns_manage_reason|escape}</p>{/if}
        <p>If an invoice is unpaid, pay it to get the service back.
            {if isset($unpaidInvoice) && $unpaidInvoice}
                <a href="viewinvoice.php?id={$unpaidInvoice|escape}">Pay the open invoice</a>.
            {else}
                <a href="clientarea.php?action=invoices">See your invoices</a>.
            {/if}</p>
    {elseif $paneldns_status == 'suspended'}
        <div class="alert alert-warning">DNS changes are paused for this service. Contact support to find out why.</div>
    {elseif $paneldns_sub_client_id && $paneldns_can_manage}
        <div class="dnsm-actions">
            <a class="btn btn-primary" href="clientarea.php?action=productdetails&amp;id={$serviceid|escape}&amp;customAction=zones#dns-manager">Manage DNS</a>
            <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$serviceid|escape}&amp;customAction=sso">Open DNS control panel</a>
        </div>
    {elseif $paneldns_manage_reason && !$paneldns_notice}
        {* WHMCS-PERM-01: no DNS buttons for a user who may not manage DNS. *}
        <p>{$paneldns_manage_reason|escape}</p>
    {elseif !$paneldns_error && !$paneldns_sub_client_id}
        <p>We're still setting this up. If it isn't ready soon, contact support.</p>
    {/if}

    {if $paneldns_usage}
        {* RECORD-LIMIT-01: the record count is over all domains, the limit is per domain. *}
        <p class="dnsm-section">
            <strong>{$paneldns_usage.zones|escape}{if $paneldns_limits.zones > 0} of {$paneldns_limits.zones|escape}{/if}</strong> domains used,
            <strong>{$paneldns_usage.records|escape}</strong> records in total{if $paneldns_limits.records > 0} (up to {$paneldns_limits.records|escape} per domain){/if}.
            {if $paneldns_limits.zones > 0 && $paneldns_usage.zones >= $paneldns_limits.zones && isset($packagesupgrade) && $packagesupgrade}
                <a href="upgrade.php?type=package&amp;id={$serviceid|escape}">Upgrade to add more domains</a>.
            {/if}
        </p>
    {/if}

    {if $paneldns_zones_health}
        <section class="dnsm-section" aria-labelledby="dnsm-issues">
            <h3 id="dnsm-issues">Domains that are not active</h3>
            <ul class="dnsm-list">
            {foreach $paneldns_zones_health as $zone}
                <li><div><strong>{$zone.name|escape}</strong>: {$zone.label|escape}. {$zone.help|escape}</div></li>
            {/foreach}
            </ul>
        </section>
    {/if}

    {* NS-01: shown even when the live data is missing, so customers know where to point domains. *}
    {if $paneldns_nameservers}
        <section class="dnsm-section" aria-labelledby="dnsm-nameservers">
            <h3 id="dnsm-nameservers">Nameservers</h3>
            <p>Where you bought your domain, set its nameservers to these:</p>
            <ul class="dnsm-ns dnsm-mono">
                {foreach $paneldns_nameservers as $ns}<li>{$ns|escape}</li>{/foreach}
            </ul>
        </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
