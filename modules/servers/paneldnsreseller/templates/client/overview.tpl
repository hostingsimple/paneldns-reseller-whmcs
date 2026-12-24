{* The service's overview: usage, nameservers and the way into the DNS pages. WHMCS prints
   it as module output, below its own billing details. *}
<div class="dnsm" id="dns-manager" lang="{$dns_t.html_lang|escape}">
<style>{$ui_css nofilter}</style>

    <h3>{$dns_t.nav_label|escape}</h3>
    <p>{$dns_t.ov_intro|escape}</p>

    {if $paneldns_notice}
        <div class="alert alert-info" role="status" tabindex="-1" data-dnsm-message>{$paneldns_notice|escape}</div>
    {/if}
    {if $paneldns_error}
        <div class="alert alert-danger" role="alert">
            <p>{$paneldns_error|escape}</p>
            <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$serviceid|escape}#dns-manager">{$dns_t.try_again|escape}</a>
        </div>
    {/if}

    {if $service_suspended}
        {if !$paneldns_notice}<p>{$paneldns_manage_reason|escape}</p>{/if}
        <p>{$dns_t.ov_unpaid|escape}
            {if isset($unpaidInvoice) && $unpaidInvoice}
                <a href="viewinvoice.php?id={$unpaidInvoice|escape}">{$dns_t.ov_pay|escape}</a>
            {else}
                <a href="clientarea.php?action=invoices">{$dns_t.ov_invoices|escape}</a>
            {/if}</p>
    {elseif $paneldns_status == 'suspended'}
        <div class="alert alert-warning">{$dns_t.ov_paused|escape}</div>
    {elseif $paneldns_sub_client_id && $paneldns_can_manage}
        <div class="dnsm-actions">
            <a class="btn btn-primary" href="clientarea.php?action=productdetails&amp;id={$serviceid|escape}&amp;customAction=zones#dns-manager">{$dns_t.manage_dns|escape}</a>
            <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$serviceid|escape}&amp;customAction=sso">{$dns_t.open_portal|escape}</a>
        </div>
    {elseif $paneldns_manage_reason && !$paneldns_notice}
        {* WHMCS-PERM-01: no DNS buttons for a user who may not manage DNS. *}
        <p>{$paneldns_manage_reason|escape}</p>
    {elseif !$paneldns_error && !$paneldns_sub_client_id}
        <p>{$dns_t.not_ready|escape}</p>
    {/if}

    {if $paneldns_usage}
        {* RECORD-LIMIT-01: the record count is over all domains, the limit is per domain. *}
        <p class="dnsm-section">
            {if $paneldns_limits.zones > 0}{$dns_t.domains_used_of|replace:':used':$paneldns_usage.zones|replace:':limit':$paneldns_limits.zones|escape}{else}{$dns_t.domains_used|replace:':used':$paneldns_usage.zones|escape}{/if}
            {$dns_t.records_total|replace:':count':$paneldns_usage.records|escape}{if $paneldns_limits.records > 0} {$dns_t.records_per_domain|replace:':limit':$paneldns_limits.records|escape}{/if}
            {if $paneldns_limits.zones > 0 && $paneldns_usage.zones >= $paneldns_limits.zones && isset($packagesupgrade) && $packagesupgrade}
                <a href="upgrade.php?type=package&amp;id={$serviceid|escape}">{$dns_t.upgrade|escape}</a>
            {/if}
        </p>
    {/if}

    {if $paneldns_zones_health}
        <section class="dnsm-section" aria-labelledby="dnsm-issues">
            <h3 id="dnsm-issues">{$dns_t.ov_issues|escape}</h3>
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
            <h3 id="dnsm-nameservers">{$dns_t.nameservers|escape}</h3>
            <p>{$dns_t.ov_ns_help|escape}</p>
            <ul class="dnsm-ns dnsm-mono">
                {foreach $paneldns_nameservers as $ns}<li>{$ns|escape}</li>{/foreach}
            </ul>
        </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
