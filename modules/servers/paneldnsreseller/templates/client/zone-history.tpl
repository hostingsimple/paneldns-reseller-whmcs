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
    <h2>{$dns_t.hist_title|replace:':name':$zone.name|escape}</h2>
    <p>{$dns_t.hist_intro|escape} {$dns_t.hist_note|escape}</p>

    {if $error}
        <div class="alert alert-danger" role="alert">
            <p>{$error|escape}</p>
            <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.try_again|escape}</a>
        </div>
    {elseif $changes|@count == 0}
        <p>{if $pager.page > 1}{$dns_t.hist_empty_page|escape}{else}{$dns_t.hist_empty|escape}{/if}</p>
    {else}
        <table class="table" role="table" aria-label="{$dns_t.history|escape}">
            <thead role="rowgroup">
                <tr role="row">
                    <th role="columnheader" scope="col">{$dns_t.hist_when|escape}</th>
                    <th role="columnheader" scope="col">{$dns_t.hist_what|escape}</th>
                    <th role="columnheader" scope="col" class="dnsm-value">{$dns_t.value|escape}</th>
                    <th role="columnheader" scope="col" class="dnsm-actions-cell">{$dns_t.actions|escape}</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
            {foreach $changes as $c}
                <tr role="row">
                    <td role="cell" data-label="{$dns_t.hist_when|escape}"><span class="dnsm-date">{$c.when|escape}</span><div class="dnsm-help">{$dns_t.hist_by|replace:':who':$c.who|escape}</div></td>
                    <td role="cell" data-label="{$dns_t.hist_what|escape}"><strong>{$c.did|escape}</strong> {$c.type|escape} <span class="dnsm-mono">{$c.host|escape}</span>{if $c.was}<div class="dnsm-help">{$dns_t.hist_was_name|replace:':name':$c.was|escape}</div>{/if}{if $c.is_undo}<div class="dnsm-help">{$dns_t.hist_is_undo|escape}</div>{/if}</td>
                    <td role="cell" data-label="{$dns_t.value|escape}">
                        {if $c.before}<div>{if $c.before && $c.after}<span class="dnsm-help">{$dns_t.hist_before|escape}</span> {/if}<span class="dnsm-mono">{$c.before.content|escape}</span>{if $c.before.priority != ''} <span class="dnsm-help">{$dns_t.priority_n|replace:':n':$c.before.priority|escape}</span>{/if}{if $c.before.ttl != ''} <span class="dnsm-help">{$dns_t.hist_ttl|replace:':n':$c.before.ttl|escape}</span>{/if}</div>{/if}
                        {if $c.after}<div>{if $c.before && $c.after}<span class="dnsm-help">{$dns_t.hist_after|escape}</span> {/if}<span class="dnsm-mono">{$c.after.content|escape}</span>{if $c.after.priority != ''} <span class="dnsm-help">{$dns_t.priority_n|replace:':n':$c.after.priority|escape}</span>{/if}{if $c.after.ttl != ''} <span class="dnsm-help">{$dns_t.hist_ttl|replace:':n':$c.after.ttl|escape}</span>{/if}</div>{/if}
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
