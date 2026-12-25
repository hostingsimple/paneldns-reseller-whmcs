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
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message{if !$form.id} id="dnsm-edit"{/if}>{$flash.msg|escape}</div>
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
                {if $zone_head.redirects}<li><a aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-redirect" aria-hidden="true"></span>{$dns_t.redirects|escape}</a></li>{/if}
                {if $zone_head.history}<li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=history&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-clock" aria-hidden="true"></span>{$dns_t.history|escape}</a></li>{/if}
            </ul>
        </nav>
    </div>

    <h2>{$dns_t.redirects_title|replace:':name':$zone.name|escape}</h2>
    <p class="dnsm-intro">{$dns_t.redirects_intro|escape}</p>
    {if !$zone_live}<div class="alert alert-warning">{$dns_t.zone_not_live|escape}</div>{/if}

    {if $error}
        <div class="alert alert-danger" role="alert">
            <p>{$error|escape}</p>
            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-sync" aria-hidden="true"></span>{$dns_t.try_again|escape}</a>
        </div>
    {elseif $redirects|@count == 0}
        <div class="dnsm-empty"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i dnsm-i-redirect"></span></span><p>{$dns_t.redirects_empty|escape}</p></div>
    {else}
        <table class="table dnsm-rows" role="table" aria-label="{$dns_t.redirects|escape}">
            <thead role="rowgroup">
                <tr role="row">
                    <th role="columnheader" scope="col" class="dnsm-w-from">{$dns_t.redirect_from|escape}</th>
                    <th role="columnheader" scope="col" class="dnsm-w-to">{$dns_t.redirect_to|escape}</th>
                    <th role="columnheader" scope="col">{$dns_t.status|escape}</th>
                    <th role="columnheader" scope="col" class="dnsm-actions-cell">{$dns_t.actions|escape}</th>
                </tr>
            </thead>
            <tbody role="rowgroup">
            {foreach $redirects as $r}
                <tr role="row">
                    <td role="cell" data-label="{$dns_t.redirect_from|escape}" data-plain class="dnsm-mono">{if isset($r.sub) && $r.sub != ''}<span class="dnsm-host">{$r.sub|escape}</span><wbr><span class="dnsm-dim">.{$zone.name|escape}</span>{else}<span class="dnsm-host">{$r.host|escape}</span>{/if}</td>
                    <td role="cell" data-label="{$dns_t.redirect_to|escape}" data-plain><div class="dnsm-to"><span class="dnsm-i dnsm-i-arrow" aria-hidden="true"></span><div>{if $r.parked}{$dns_t.redirect_parked|escape}{else}<span class="dnsm-mono">{$r.target|escape}</span>{/if}</div></div></td>
                    <td role="cell" data-label="{$dns_t.status|escape}" data-plain><span class="dnsm-pill" data-s="{if !$r.enabled}mute{elseif $r.help}warn{else}ok{/if}">{$r.state|escape}</span>{if $r.help}<div class="dnsm-help">{$r.help|escape}</div>{/if}</td>
                    <td role="cell" class="dnsm-actions-cell">
                        <div class="dnsm-actions">
                            <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}&amp;edit={$r.id|escape}#dnsm-edit" aria-label="{$dns_t.redirect_edit_label|replace:':name':$r.host|escape}"><span class="dnsm-i dnsm-i-edit" aria-hidden="true"></span>{$dns_t.edit|escape}</a>
                            <a class="btn btn-sm dnsm-quiet" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirect-delete&amp;zone={$zone.id|escape}&amp;redirect={$r.id|escape}#dns-manager" aria-label="{$dns_t.redirect_delete_label|replace:':name':$r.host|escape}"><span class="dnsm-i dnsm-i-trash" aria-hidden="true"></span>{$dns_t.delete|escape}</a>
                        </div>
                    </td>
                </tr>
            {/foreach}
            </tbody>
        </table>
    {/if}

    {if $zone_live && !$error}
    <section class="dnsm-section dnsm-panel" aria-labelledby="dnsm-redirect-title"{if $form.id} id="dnsm-edit"{/if}>
        <div class="dnsm-ph"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i dnsm-i-redirect"></span></span><h3 id="dnsm-redirect-title">{if $form.id}{$dns_t.redirect_edit|replace:':name':$form.host|escape}{else}{$dns_t.redirect_add|escape}{/if}</h3></div>
        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction={if $form.id}do-redirect-update{else}do-redirect-create{/if}#dns-manager">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="enc" value="&amp;&quot;">
            <input type="hidden" name="zone_id" value="{$zone.id|escape}">
            {if $form.id}<input type="hidden" name="redirect_id" value="{$form.id|escape}">{/if}

            {* From, arrow, to: side by side where there is room. *}
            {if !$form.id && !$form.parked}<div class="dnsm-pair">{/if}
            {if !$form.id}
                <div class="form-group">
                    <label for="dnsm-from">{$dns_t.name|escape}</label>
                    <input type="text" class="form-control" id="dnsm-from" name="name" value="{$form.name|escape}" maxlength="253" autocapitalize="none" spellcheck="false" autocomplete="off" aria-describedby="dnsm-from-help">
                    <p class="dnsm-help" id="dnsm-from-help">{$dns_t.name_help|replace:':name':$zone.name|escape} {$dns_t.example|escape} <span class="dnsm-mono">www</span></p>
                </div>
            {/if}
            {if !$form.parked}
                {if !$form.id}<span class="dnsm-i dnsm-i-arrow" aria-hidden="true"></span>{/if}
                <div class="form-group{if $form.id} dnsm-narrow{/if}">
                    <label for="dnsm-to">{$dns_t.redirect_target|escape}</label>
                    <input type="text" inputmode="url" class="form-control" id="dnsm-to" name="target" value="{$form.target|escape}" maxlength="2048" required autocapitalize="none" spellcheck="false" autocomplete="off" aria-describedby="dnsm-to-help">
                    <p class="dnsm-help" id="dnsm-to-help">{$dns_t.redirect_target_help|escape}</p>
                </div>
                {if !$form.id}</div>{/if}
                <div class="form-group dnsm-narrow">
                    <label for="dnsm-code">{$dns_t.redirect_kind|escape}</label>
                    <select class="form-control custom-select" id="dnsm-code" name="code" aria-describedby="dnsm-code-help">
                        <option value="301"{if $form.code == 301} selected{/if}>{$dns_t.redirect_301|escape}</option>
                        <option value="302"{if $form.code == 302} selected{/if}>{$dns_t.redirect_302|escape}</option>
                        {if $form.code == 307}<option value="307"{if $form.code == 307} selected{/if}>{$dns_t.redirect_307|escape}</option>{/if}
                        {if $form.code == 308}<option value="308"{if $form.code == 308} selected{/if}>{$dns_t.redirect_308|escape}</option>{/if}
                    </select>
                    <p class="dnsm-help" id="dnsm-code-help">{$dns_t.redirect_kind_help|escape}</p>
                </div>
                <label class="dnsm-check"><input type="checkbox" name="keep_path" value="1"{if $form.keep_path} checked{/if}> <span>{$dns_t.redirect_keep_path|escape}</span></label>
                <label class="dnsm-check"><input type="checkbox" name="keep_query" value="1"{if $form.keep_query} checked{/if}> <span>{$dns_t.redirect_keep_query|escape}</span></label>
            {/if}
            {if $form.id}
                <label class="dnsm-check"><input type="checkbox" name="enabled" value="1"{if $form.enabled} checked{/if}> <span>{$dns_t.redirect_enabled|escape}</span></label>
            {else}
                <div class="alert alert-warning" style="margin:18px 0 0">{$dns_t.redirect_replaces|escape}</div>
            {/if}
            <div class="dnsm-actions dnsm-submit">
                <button type="submit" class="btn btn-primary">{if $form.id}{$dns_t.redirect_save|escape}{else}{$dns_t.redirect_add|escape}{/if}</button>
                {if $form.id}<a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=redirects&amp;zone={$zone.id|escape}#dns-manager">{$dns_t.cancel|escape}</a>{/if}
            </div>
        </form>
    </section>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
