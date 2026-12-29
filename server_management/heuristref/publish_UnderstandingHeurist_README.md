# Publishing Understanding Heurist

Keep `publish_UnderstandingHeurist.sh` in `server_management/heuristref`, alongside
the BookStack snapshot scripts. Run it on heuristref.net with Bash and Python 3
(standard library only), with mdBook installed. It does not call the BookStack
API or need an API token: its input is the completed local export.

For version 7, the default input is the single matching directory under:

```text
/var/www/html/HEURIST/HEURIST_FILESTORE/_BOOKSTACK/daily_MD_JSon_files_snapshot/*_Understanding_Heurist_*_Version_7
```

The output is the built static site, including `index.html`, search, and images:

```text
/var/www/html/HEURIST/HEURIST_SUPPORT/Understanding_Heurist_7/
```

No `h7-alpha` checkout is needed. The BookStack book ID and Heurist version are
independent. Run these commands from the directory containing the script:

```bash
# Build and validate without replacing the published manual.
sudo /bin/bash ./publish_UnderstandingHeurist.sh 7 --check

# Build, validate, and publish.
sudo /bin/bash ./publish_UnderstandingHeurist.sh 7
```

mdBook is discovered on `PATH`, falling back to `/usr/local/bin/mdbook`. If it
was installed elsewhere, pass its absolute path with `--mdbook`, including in
cron. Use `--snapshot /absolute/path/to/export` to select an export explicitly.
`--help` lists all options.

Run publication only after `BookStack_MD_JSon_PNG_Snapshot.sh` completes
successfully. For an existing root cron job, chain the publisher with `&&`;
do not rely on two scheduled times to prevent overlapping an export and a
build. 

```bash
$HPATHPUB=/var/www/html/HEURIST/h7-alpha/server_management/heuristref
sudo /bin/bash $HPATHPUB/BookStack_MD_JSon_PNG_Snapshot.sh && sudo /bin/bash $HPATHPUB/publish_UnderstandingHeurist.sh 7 --mdbook /usr/local/bin/mdbook
ls -lt
```

Publication uses a per-version lock and a temporary build outside
`HEURIST_SUPPORT`. A build or validation failure leaves the existing manual
untouched. Replacement uses two directory renames, so there is a brief interval
when the destination is absent. If the second rename fails, the script attempts
to restore the old directory; if restoration also fails, it reports the retained
backup path for manual recovery.

The script creates `HEURIST_SUPPORT` if needed. It requires a real directory on
the same filesystem as `/var/www/html/HEURIST`. Published ownership is
`root:heurist`, with directory mode `2750` and file mode `0640`. The web server
must be able to read through the `heurist` group and traverse the parent
directories. World-writable snapshot inputs are rejected for publication.
The snapshot exporter removes other-write permission before syncing. For an
existing snapshot with the reported world-writable `files` directory, fix that
directory once on heuristref.net:

```bash
sudo chmod o-w /var/www/html/HEURIST/HEURIST_FILESTORE/_BOOKSTACK/daily_MD_JSon_files_snapshot/7_Understanding_Heurist_2026_Vsn_7/files
```

`data.json` defines the current pages, ordering, and portable asset references.
Leftover Markdown exports for deleted pages generate a warning and are ignored.
Missing current page exports, assets, and unresolved portable references stop the
build. Links still pointing to the live BookStack site generate warnings; they
may require internet access. This publishes all pages in the selected book by
default, including editorial or draft pages. To omit particular pages, repeat
`--exclude-page ID`; references to omitted pages will stop the build.

This publisher creates no archive or distribution manifest. Any existing
distribution process must include this new support directory separately.

Validation against the repository's version 7 snapshot with mdBook 0.5.4 produced
25 pages, three chapters, and 317 images, with no unresolved portable references.
BookStack HTML code-block line breaks are encoded as HTML newline entities
before Markdown parsing, preventing spurious HTML-tag warnings. A build with
this correction produced no mdBook warnings and preserved the decoded text of
all 40 preformatted blocks exactly. The local build was tested on Windows with
the POSIX asset-permission check bypassed in the test
harness. Linux ownership, web-server access, and the installed mdBook version
still need to be checked using `--check` and the first publication on heuristref.net.
