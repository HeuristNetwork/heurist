{*
  Blog featured: a large card of a blog post (record type Blog entry 2-7) for a carousel: image (2-39), title and
  short summary (2-3); without a summary the start of the text (2-4).

  Used by the website template Blog (Cards: the featured carousel).
  Do not delete or rename it: the Blog pages of the websites find it by its file name.
  Use: the report must be marked "Single record (card)".
  Styles are inline: without authorisation of the database, reports lose <style> blocks.
*}
{$imageField = $heurist->dty_id('2-39')}
{$imageKey = "f`$imageField`"}
{$summaryField = $heurist->dty_id('2-3')}
{$summaryKey = "f`$summaryField`"}
{$textField = $heurist->dty_id('2-4')}
{$textKey = "f`$textField`"}
{foreach $results as $id}
{$r = $heurist->getRecord($id)}
{if $r}
<div data-heurist-rec="{$r.recID}" style="display:flex;flex-direction:column;gap:8px;">
  {if !empty($r[$imageKey])}
  <img src="{$r[$imageKey]}" alt="" style="width:100%;height:320px;object-fit:cover;">
  {/if}
  <div style="font-size:1.4em;font-weight:bold;">{$r.recTitle}</div>
  <div style="color:#6b7280;">{$r.recAdded|date_format:"%e %B %Y"}</div>
  {if !empty($r[$summaryKey])}
  <div>{$r[$summaryKey]}</div>
  {elseif !empty($r[$textKey])}
  <div>{$r[$textKey]|strip_tags|truncate:250}</div>
  {/if}
</div>
{/if}
{/foreach}
