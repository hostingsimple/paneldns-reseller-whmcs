<div class="dnsm" id="dns-manager" lang="{$dns_t.html_lang|escape}">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="{$dns_t.nav_label|escape}">
        <ul>
            <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}"><span class="dnsm-i dnsm-i-home" aria-hidden="true"></span>{$dns_t.nav_service|escape}</a></li>
            <li><a aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager"><span class="dnsm-i dnsm-i-globe" aria-hidden="true"></span>{$dns_t.nav_domains|escape}</a></li>
            <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager"><span class="dnsm-i dnsm-i-up" aria-hidden="true"></span>{$dns_t.nav_import|escape}</a></li>
            <li class="dnsm-last"><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=portal&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-out" aria-hidden="true"></span>{$dns_t.open_zone_portal|escape}</a></li>
        </ul>
    </nav>


    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}


    <div class="dnsm-hero dnsm-hero-z">
        <div class="dnsm-hero-top">
            <span class="dnsm-tile" aria-hidden="true"><span class="dnsm-i dnsm-i-globe"></span></span>
            <div class="dnsm-hero-text">
                <div class="dnsm-title"><strong>{$zone.name|escape}</strong>{if $zone_head.label}<span class="dnsm-pill" data-s="{$zone_head.tone|escape}">{$zone_head.label|escape}</span>{/if}</div>
            </div>
        </div>
        <nav class="dnsm-tabs" aria-label="{$zone.name|escape}">
            <ul>
                <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-list" aria-hidden="true"></span>{$dns_t.records|escape}</a></li>
                <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=nameservers&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-server" aria-hidden="true"></span>{$dns_t.nameservers|escape}</a></li>
                {if $zone_head.live}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=email&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-mail" aria-hidden="true"></span>{$dns_t.email_service|escape}</a></li>{/if}
                {* Only what this PanelDNS and the reseller's plan have. *}
                {if $zone_head.redirects}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-redirect" aria-hidden="true"></span>{$dns_t.redirects|escape}</a></li>{/if}
                {if $zone_head.history}<li><a aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-clock" aria-hidden="true"></span>{$dns_t.history|escape}</a></li>{/if}
            </ul>
        </nav>
    </div>

    <h2>{$dns_t.hist_title|replace:':name':$zone.name|escape}</h2>
    <p class="dnsm-intro">{$dns_t.hist_intro|escape} {$dns_t.hist_note|escape}</p>

    {if $error}
        <div class="alert alert-danger" role="alert">
            <p>{$error|escape}</p>
            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-sync" aria-hidden="true"></span>{$dns_t.try_again|escape}</a>
        </div>
    {elseif $changes|@count == 0}
        <div class="dnsm-empty"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i dnsm-i-clock"></span></span><p>{if $pager.page > 1}{$dns_t.hist_empty_page|escape}{else}{$dns_t.hist_empty|escape}{/if}</p></div>
    {else}
        <table class="table" role="table" aria-label="{$dns_t.history|escape}">
            <thead role="rowgroup">
                <tr role="row">
                    <th role="columnheader" scope="col">{$dns_t.hist_when|escape}</th>
                    <th role="columnheader" scope="col">{$dns_t.hist_what|escape}</th>
                    <th role="columnheader" scope="col">{$dns_t.value|escape}</th>
                    <th role="columnheader" scope="col" class="dnsm-actions-cell">{$dns_t.actions|escape}</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
            {foreach $changes as $c}
                <tr role="row">
                    <td role="cell" data-label="{$dns_t.hist_when|escape}" data-plain><span class="dnsm-date">{$c.when|escape}</span><div class="dnsm-help">{$dns_t.hist_by|replace:':who':$c.who|escape}</div></td>
                    <td role="cell" data-label="{$dns_t.hist_what|escape}" data-plain><div class="dnsm-what"><span class="dnsm-do" data-s="{if !$c.before}ok{elseif !$c.after}bad{else}warn{/if}"><span class="dnsm-i {if !$c.before}dnsm-i-added{elseif !$c.after}dnsm-i-minus{else}dnsm-i-sync{/if}" aria-hidden="true"></span>{$c.did|escape}</span> <span class="dnsm-type" data-t="{$c.type|escape}">{$c.type|escape}</span></div> <div class="dnsm-mono" style="margin-top:4px">{if isset($c.sub) && $c.sub != ''}<span class="dnsm-host">{$c.sub|escape}</span><wbr><span class="dnsm-dim">.{$zone.name|escape}</span>{else}<span class="dnsm-host">{$c.host|escape}</span>{/if}</div>{if $c.was}<div class="dnsm-help">{$dns_t.hist_was_name|replace:':name':$c.was|escape}</div>{/if}{if $c.is_undo}<div class="dnsm-help">{$dns_t.hist_is_undo|escape}</div>{/if}</td>
                    <td role="cell" data-label="{$dns_t.value|escape}" data-plain><div class="{if $c.before && $c.after}dnsm-diff{/if}">
                        {if $c.before}<div>{if $c.before && $c.after}<span class="dnsm-help" style="margin:0">{$dns_t.hist_before|escape}</span> {/if}<div><span class="dnsm-mono">{$c.before.content|escape}</span>{if $c.before.priority != ''} <span class="dnsm-help">{$dns_t.priority_n|replace:':n':$c.before.priority|escape}</span>{/if}{if $c.before.ttl != ''} <span class="dnsm-help">{$dns_t.hist_ttl|replace:':n':$c.before.ttl|escape}</span>{/if}</div></div>{/if}
                        {if $c.after}<div>{if $c.before && $c.after}<span class="dnsm-help" style="margin:0">{$dns_t.hist_after|escape}</span> {/if}<div><span class="dnsm-mono">{$c.after.content|escape}</span>{if $c.after.priority != ''} <span class="dnsm-help">{$dns_t.priority_n|replace:':n':$c.after.priority|escape}</span>{/if}{if $c.after.ttl != ''} <span class="dnsm-help">{$dns_t.hist_ttl|replace:':n':$c.after.ttl|escape}</span>{/if}</div></div>{/if}</div>
                    </td>
                    <td role="cell" class="dnsm-actions-cell">
                        {if $c.undo}
                            <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-undo#dns-manager">
                                <input type="hidden" name="csrf" value="{$csrf|escape}">
                                {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
                                <input type="hidden" name="zone_id" value="{$zone.id|escape}">
                                <input type="hidden" name="change_id" value="{$c.id|escape}">
                                <input type="hidden" name="dnspage" value="{$pager.page|escape}">
                                <button type="submit" class="btn btn-default btn-sm" aria-label="{$dns_t.undo_label|replace:':when':$c.when|replace:':type':$c.type|replace:':host':$c.host|escape}">{$dns_t.undo|escape}</button>
                            </form>
                        {elseif $c.why_not}
                            <span class="dnsm-help">{$c.why_not|escape}</span>
                        {/if}
                    </td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    {/if}
    {if $pager.pages > 1}
        <nav class="dnsm-pager" aria-label="{$dns_t.hist_pages|escape}">
            {if $pager.prev}<a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}&amp;dnspage={$pager.prev|escape}#dns-manager">{$dns_t.previous|escape}</a>{/if}
            <span>{$dns_t.page_of|replace:':pages':$pager.pages|replace:':page':$pager.page|escape}</span>
            {if $pager.next}<a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}&amp;dnspage={$pager.next|escape}#dns-manager">{$dns_t.next|escape}</a>{/if}
        </nav>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
