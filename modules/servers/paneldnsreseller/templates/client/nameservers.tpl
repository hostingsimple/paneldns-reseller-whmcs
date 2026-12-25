<div class="dnsm" id="dns-manager" lang="{$dns_t.html_lang|escape}">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="{$dns_t.nav_label|escape}">
        <ul class="nav nav-tabs">
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}">{$dns_t.nav_service|escape}</a></li>
            <li class="nav-item active"><a class="nav-link active" aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">{$dns_t.nav_domains|escape}</a></li>
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager">{$dns_t.nav_import|escape}</a></li>
        </ul>
    </nav>

    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}

    <p><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.back_to|replace:':name':$zone.name|escape}</a></p>
    <h2>{$dns_t.ns_title|replace:':name':$zone.name|escape}</h2>
    {if !$zone_live}
        <div class="alert alert-warning">{$dns_t.ns_not_live|escape}</div>
    {else}
        <p>{$dns_t.ns_about|escape}</p>
        <ul class="dnsm-ns dnsm-mono">{foreach $new_ns as $ns}<li>{$ns|escape}</li>{/foreach}</ul>

        <section class="dnsm-section" aria-labelledby="dnsm-check">
            <h3 id="dnsm-check">{$dns_t.ns_check_title|escape}</h3>
            {if $check}
                <div role="status">
                {if $check.state == 'here'}
                    <p>{$dns_t.ns_here|escape}</p>
                {elseif $check.state == 'partly'}
                    <p>{$dns_t.ns_partly|escape}</p>
                {elseif $check.state == 'elsewhere'}
                    <p>{$dns_t.ns_elsewhere|escape}</p>
                {else}
                    <p>{$dns_t.ns_unknown|escape}</p>
                {/if}
                {if $check.seen|@count > 0}<p id="dnsm-seen">{$dns_t.ns_seen|escape}</p><ul class="dnsm-ns dnsm-mono" aria-labelledby="dnsm-seen">{foreach $check.seen as $ns}<li>{$ns|escape}</li>{/foreach}</ul>{/if}
                <p class="dnsm-help">{$dns_t.checked_on|replace:':when':$check.when|escape}</p>
                </div>
            {/if}
            {if $can_look}
            <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-ns-check#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                <button type="submit" class="btn btn-default">{if $check}{$dns_t.check_again|escape}{else}{$dns_t.check_now|escape}{/if}</button>
            </form>
            {else}
                <p>{$dns_t.ns_cannot_check|escape}</p>
            {/if}
        </section>

        <section class="dnsm-section" aria-labelledby="dnsm-change">
            <h3 id="dnsm-change">{$dns_t.ns_change|escape}</h3>
            {if $can && $is_set}
                <p>{$dns_t.ns_is_set|escape}</p>
            {else}
                {if $is_empty}
                    <div class="alert alert-warning">{$dns_t.ns_empty|escape} <a class="alert-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=scan&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.copy_records|escape}</a></div>
                {else}
                    <p>{$dns_t.ns_last|escape} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=scan&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.copy_records|escape}</a></p>
                {/if}
                {if $can}
                    <table class="table" role="table" aria-labelledby="dnsm-change">
                        <thead role="rowgroup"><tr role="row"><th role="columnheader" scope="col">{$dns_t.now|escape}</th><th role="columnheader" scope="col">{$dns_t.after|escape}</th></tr></thead>
                        <tbody role="rowgroup"><tr role="row">
                            <td role="cell" data-label="{$dns_t.now|escape}" class="dnsm-mono">{foreach $old_ns as $ns}<div>{$ns|escape}</div>{/foreach}</td>
                            <td role="cell" data-label="{$dns_t.after|escape}" class="dnsm-mono">{foreach $new_ns as $ns}<div>{$ns|escape}</div>{/foreach}</td>
                        </tr></tbody>
                    </table>
                    <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-nameservers#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                        <input type="hidden" name="plan" value="{$plan|escape}">
                        <p>{$dns_t.ns_dnssec|escape}</p>
                        <label class="dnsm-check">
                            <input type="checkbox" name="ds_ok" value="1" required>
                            <span>{$dns_t.ns_dnssec_ok|escape}</span>
                        </label>
                        <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-primary">{$dns_t.ns_button|replace:':name':$zone.name|escape}</button></div>
                    </form>
                {else}
                    <p>{$why|escape}</p>
                    <p>{$dns_t.ns_by_hand|escape}</p>
                {/if}
            {/if}
        </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
