{*
  Blog news feed: a small card of a blog post (record type Blog entry 2-7): image (2-39) 400x200 and the title below.
  A post without an image shows its title only.

  Used by the website template Blog (Cards: the news feed column and the blog record page).
  Do not delete or rename it: the Blog pages of the websites find it by its file name.
  Use: the report must be marked "Single record (card)".
  Styles are inline: without authorisation of the database, reports lose <style> blocks.
*}
{$imageField = $heurist->dty_id('2-39')}
{$imageKey = "f`$imageField`"}
{foreach $results as $id}
{$r = $heurist->getRecord($id)}
{if $r}
<div data-heurist-rec="{$r.recID}" style="display:flex;flex-direction:column;gap:6px;margin-bottom:12px;">
  {if !empty($r[$imageKey])}
  <img src="{$r[$imageKey]}" alt="" style="width:400px;max-width:100%;height:200px;object-fit:cover;">
  {/if}
  <div style="font-weight:bold;">{$r.recTitle}</div>
  <div style="font-size:11px;color:#6b7280;">{$r.recAdded|date_format:"%e %B %Y"}</div>
</div>
{/if}
{/foreach}
