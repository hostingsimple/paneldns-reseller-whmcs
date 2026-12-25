<div class="dnsm" id="dns-manager" lang="{$dns_t.html_lang|escape}">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="{$dns_t.nav_label|escape}">
        <ul>
            <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}"><span class="dnsm-i dnsm-i-home" aria-hidden="true"></span>{$dns_t.nav_service|escape}</a></li>
            <li><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager"><span class="dnsm-i dnsm-i-globe" aria-hidden="true"></span>{$dns_t.nav_domains|escape}</a></li>
            <li><a aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager"><span class="dnsm-i dnsm-i-up" aria-hidden="true"></span>{$dns_t.nav_import|escape}</a></li>
            {if $chosen}
            <li class="dnsm-last"><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=portal&amp;zone={$chosen.id|escape}#dns-manager"><span class="dnsm-i dnsm-i-out" aria-hidden="true"></span>{$dns_t.open_zone_portal|escape}</a></li>
            {else}
            <li class="dnsm-last"><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=sso#dns-manager"><span class="dnsm-i dnsm-i-out" aria-hidden="true"></span>{$dns_t.open_portal|escape}</a></li>
            {/if}
        </ul>
    </nav>


    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}


    <div class="dnsm-hero"><div class="dnsm-hero-top">
        <span class="dnsm-tile" aria-hidden="true"><span class="dnsm-i dnsm-i-up"></span></span>
        <div class="dnsm-hero-text"><div class="dnsm-title"><h2>{$dns_t.import_title|escape}</h2></div>{if $zones|@count > 0 && !$chosen}<p>{$dns_t.import_which|escape}</p>{/if}</div>
    </div></div>

    {if $zones|@count == 0}
        <div class="dnsm-empty"><span class="dnsm-tile dnsm-tile-s" aria-hidden="true"><span class="dnsm-i dnsm-i-globe"></span></span><p>{$dns_t.import_no_domains|escape}</p><a class="btn btn-primary" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-create#dns-manager"><span class="dnsm-i dnsm-i-plus" aria-hidden="true"></span>{$dns_t.add_domain|escape}</a></div>
    {elseif !$chosen}
        <ul class="dnsm-list">
        {foreach $zones as $z}
            <li>
                <span class="dnsm-grow dnsm-host">{$z.name|escape}</span>
                <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import&amp;zone={$z.id|escape}#dns-manager" aria-label="{$dns_t.import_into|replace:':name':$z.name|escape}">{$dns_t.choose|escape}<span class="dnsm-i dnsm-i-arrow" aria-hidden="true"></span></a>
            </li>
        {/foreach}
        </ul>
    {else}
        <p>{$dns_t.import_about|replace:':name':$chosen.name|escape}
            <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-export&amp;zone={$chosen.id|escape}">{$dns_t.download_current|escape}</a></p>
        {if $zones|@count > 1}
            <p><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager">{$dns_t.choose_other|escape}</a></p>
        {/if}

        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-zone-import#dns-manager">
            <input type="hidden" name="enc" value="&amp;&quot;">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$chosen.id|escape}">
            <div class="form-group">
                <label for="dnsm-file">{$dns_t.file_text|escape}</label>
                <textarea class="form-control dnsm-mono" id="dnsm-file" name="zone_file" rows="12" required maxlength="{$import_max|escape}"
                          autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-file-help">{$zone_file|escape}</textarea>
                <p class="dnsm-help" id="dnsm-file-help">{$dns_t.file_help|replace:':max':$import_max_label|escape}</p>
            </div>
            <label class="dnsm-check">
                <input type="checkbox" name="replace_ok" value="1" required>
                <span>{$dns_t.import_confirm|replace:':name':$chosen.name|escape}</span>
            </label>
            <div class="dnsm-actions dnsm-submit">
                <button type="submit" class="btn btn-primary">{$dns_t.import_into|replace:':name':$chosen.name|escape}</button>
                <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$chosen.id|escape}#dns-manager">{$dns_t.cancel|escape}</a>
            </div>
        </form>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
