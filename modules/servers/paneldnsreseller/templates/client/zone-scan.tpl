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
    <h2>{$dns_t.scan_title|replace:':name':$zone.name|escape}</h2>
    <p>{$dns_t.scan_about|escape}</p>
    <p>{$dns_t.scan_not_all|escape} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.scan_import|escape}</a></p>

    {if !$can_look}
        <div class="alert alert-warning">{$dns_t.scan_cannot|escape}</div>
    {else}
        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-scan#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
            <button type="submit" class="btn {if $scanned}btn-default{else}btn-primary{/if}">{if $scanned}{$dns_t.scan_again|escape}{else}{$dns_t.scan_start|escape}{/if}</button>
            <p class="dnsm-help">{$dns_t.scan_takes|escape}</p>
        </form>
    {/if}

    {if $scanned}
    <section class="dnsm-section" aria-labelledby="dnsm-found">
        <h3 id="dnsm-found">{$dns_t.scan_found|escape}</h3>
        {if $rows|@count == 0}
            <p>{if $answered}{$dns_t.scan_none|escape}{else}{$dns_t.scan_no_answer|escape}{/if}</p>
        {else}
            {if !$complete}<div class="alert alert-warning">{$dns_t.scan_incomplete|escape}</div>{/if}
            <p>{$dns_t.scan_proxy|escape}</p>
            <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-scan-add#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                <table class="table" role="table" aria-labelledby="dnsm-found">
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col">{$dns_t.add|escape}</th>
                            <th role="columnheader" scope="col">{$dns_t.type|escape}</th>
                            <th role="columnheader" scope="col" class="dnsm-name">{$dns_t.name|escape}</th>
                            <th role="columnheader" scope="col">{$dns_t.value|escape}</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                    {foreach $rows as $r}
                        <tr role="row">
                            <td role="cell" data-label="{$dns_t.add|escape}">
                                {if $r.state == 'new' || $r.state == 'differs'}
                                    <input type="checkbox" class="dnsm-tick" name="pick[]" value="{$r.id|escape}"{if $r.state == 'new'} checked{/if} aria-label="{$dns_t.add_label|replace:':type':$r.type|replace:':host':$r.host|replace:':value':$r.content|escape}">
                                {else}{$dns_t.no|escape}{/if}
                            </td>
                            <td role="cell" data-label="{$dns_t.type|escape}">{$r.type|escape}</td>
                            <td role="cell" data-label="{$dns_t.name|escape}" class="dnsm-mono">{$r.host|escape}</td>
                            <td role="cell" data-label="{$dns_t.value|escape}"><span class="dnsm-mono">{$r.content|escape}</span>
                                {if $r.type == 'MX' || $r.type == 'SRV'}<div class="dnsm-help">{$dns_t.priority_n|replace:':n':$r.priority|escape}</div>{/if}
                                {if $r.why}<div class="dnsm-help">{$r.why|escape}</div>{/if}
                            </td>
                        </tr>
                    {/foreach}
                    </tbody>
                </table>
                {if $ready > 0}
                    <div class="dnsm-actions dnsm-submit"><button type="submit" class="btn btn-primary">{$dns_t.scan_add_ticked|escape}</button></div>
                {else}
                    <p>{$dns_t.scan_complete|escape} <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.ns_change|escape}</a></p>
                {/if}
            </form>
        {/if}
    </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
