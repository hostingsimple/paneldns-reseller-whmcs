<div class="dnsm" id="dns-manager">
<style>{$ui_css nofilter}</style>

    {* The navigation is repeated in every page: include paths inside a WHMCS module are fragile. *}
    <nav class="dnsm-nav" aria-label="DNS">
        <ul class="nav nav-tabs">
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}">Service</a></li>
            <li class="nav-item"><a class="nav-link" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zones#dns-manager">Domains</a></li>
            <li class="nav-item active"><a class="nav-link active" aria-current="page" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager">Import</a></li>
        </ul>
    </nav>

    {if $flash}
        <div class="alert alert-{if $flash.type == 'success'}success{elseif $flash.type == 'warning'}warning{elseif $flash.type == 'info'}info{else}danger{/if}"
             role="{if $flash.type == 'error'}alert{else}status{/if}" tabindex="-1" data-dnsm-message>{$flash.msg|escape}</div>
    {/if}

    <h2>Import records from a file (advanced)</h2>

    {if $zones|@count == 0}
        <p>You have no domains here to import into. <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-create#dns-manager">Add a domain</a> first.</p>
    {elseif !$chosen}
        <p>Which domain is the file for?</p>
        <ul class="dnsm-list">
        {foreach $zones as $z}
            <li>
                <span>{$z.name|escape}</span>
                <a class="btn btn-default btn-sm" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import&amp;zone={$z.id|escape}#dns-manager" aria-label="Import into {$z.name|escape}">Choose</a>
            </li>
        {/foreach}
        </ul>
    {else}
        <p>The file goes into <strong>{$chosen.name|escape}</strong> and can replace the records it has now.
            <a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-export&amp;zone={$chosen.id|escape}">Download the current records</a> first, so you can put them back.</p>
        {if $zones|@count > 1}
            <p><a href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=zone-import#dns-manager">Choose another domain</a></p>
        {/if}

        <form method="post" action="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=do-zone-import#dns-manager">
            <input type="hidden" name="enc" value="&amp;&quot;">
            <input type="hidden" name="csrf" value="{$csrf|escape}">
            {if isset($token)}<input type="hidden" name="token" value="{$token|escape}">{/if}
            <input type="hidden" name="zone_id" value="{$chosen.id|escape}">
            <div class="form-group">
                <label for="dnsm-file">Text of the file</label>
                <textarea class="form-control dnsm-mono" id="dnsm-file" name="zone_file" rows="12" required maxlength="{$import_max|escape}"
                          autocapitalize="none" autocomplete="off" spellcheck="false" aria-describedby="dnsm-file-help">{$zone_file|escape}</textarea>
                <p class="dnsm-help" id="dnsm-file-help">A zone file (BIND format), as other DNS companies export it. At most {$import_max_label|escape} characters. Split a larger file and import it in parts.</p>
            </div>
            <label class="dnsm-check">
                <input type="checkbox" name="replace_ok" value="1" required>
                <span>I understand that the current records of {$chosen.name|escape} may be replaced. If the file is wrong, its website and email can stop working.</span>
            </label>
            <div class="dnsm-actions dnsm-submit">
                <button type="submit" class="btn btn-primary">Import into {$chosen.name|escape}</button>
                <a class="btn btn-default" href="clientarea.php?action=productdetails&amp;id={$service_id|escape}&amp;customAction=records&amp;zone={$chosen.id|escape}#dns-manager">Cancel</a>
            </div>
        </form>
    {/if}

<script>{$ui_js nofilter}</script>
</div>
