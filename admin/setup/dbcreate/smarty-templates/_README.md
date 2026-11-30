# Directory: /admin/setup/dbcreate/smarty-templates

## Overview

This directory contains Smarty template files (.gpl, .tpl) used for generating reports, including basic examples and specific formats like Harvard Bibliography. Gpl files are converted to local version (tpl) and copied to database storage/smarty templates subfolder.

## Key files

- `Basic (initial record types).tpl`: This is a simple Smarty report template which you can edit into something more sophisticated. It should give basic output for any database, as it uses the standard record types which are part of all databases.
- `Basic (initial record types).gpl`: Global version of Basic (initial record types).tpl. It uses concept codes instead of local codes for fields.
- `Harvard Bibliography.gpl`: Harvard Bibliography template
- `Record card.tpl`: Sample for the Card view of a record list: ID, title, thumbnail, short description. Works in any database (fields by constants).
- `Record extended view.tpl`: Sample for the Extended view of a record list: a simple version of the built-in record view.
- `Team member.tpl`: Sample card of a Person: round thumbnail, name, role (field 1252-619, when the database has it), short description.
- `Blog post format.tpl`: A blog post in full (record type Blog entry 2-7): title, date, author, categories, image, text. Used by the website template Blog (plan 27i1); do not rename.
- `Blog news feed.tpl`: Small card of a blog post: image 400x200 and title (website template Blog, news feed).
- `Blog featured.tpl`: Large card of a blog post: image, title, short summary (website template Blog, featured carousel).

A new report (Presentation set) whose file name is the name of one of these files gets its content instead of an empty file (srv `ReportTemplateStore::sample`, plan 27i1).
