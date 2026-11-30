{*
  Blog post format: one blog post (record type Blog entry 2-7) in full, in any database.
  Title, date, author (2-15), categories (2-942), image (2-39) on the left, text (2-4).
  A field the database does not have is left out.

  Used by the website template Blog (Simple list, the list of the Dynamic version, the blog record page).
  Do not delete or rename it: the Blog pages of the websites find it by its file name.
  Use: the report must be marked "Single record (card)".
  Styles are inline: without authorisation of the database, reports lose <style> blocks.
*}
{$imageField = $heurist->dty_id('2-39')}
{$imageKey = "f`$imageField`"}
{$textField = $heurist->dty_id('2-4')}
{$textKey = "f`$textField`"}
{$authorField = $heurist->dty_id('2-15')}
{$authorKey = "f`$authorField`s"}
{$categoryField = $heurist->dty_id('2-942')}
{$categoryKey = "f`$categoryField`s"}
{foreach $results as $id}
{$r = $heurist->getRecord($id)}
{if $r}
<div data-heurist-rec="{$r.recID}" style="margin-bottom:24px;">
  <h2 style="margin:0 0 4px;">{$r.recTitle}</h2>
  <div style="color:#6b7280;margin-bottom:10px;">
    {$r.recAdded|date_format:"%e %B %Y"}
    {if !empty($r[$authorKey])}
      &middot; {foreach $r[$authorKey] as $authorId}{$author = $heurist->getRecord($authorId, false)}{if $author}{$author.recTitle}{if !$authorId@last}, {/if}{/if}{/foreach}
    {/if}
    {if !empty($r[$categoryKey])}
      &middot; {foreach $r[$categoryKey] as $category}{$category.label}{if !$category@last}, {/if}{/foreach}
    {/if}
  </div>
  {if !empty($r[$imageKey])}
  <img src="{$r[$imageKey]}" alt="" style="float:left;width:300px;max-width:100%;height:auto;margin:0 16px 8px 0;">
  {/if}
  {if !empty($r[$textKey])}
  <div style="text-align:justify;">{$r[$textKey]}</div>
  {/if}
  <div style="clear:both;"></div>
</div>
{/if}
{/foreach}
