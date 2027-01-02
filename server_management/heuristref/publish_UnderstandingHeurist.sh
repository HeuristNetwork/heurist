#!/usr/bin/env bash
# Publish the BookStack Portable ZIP snapshot as a self-contained mdBook.
# Run from cron as root AFTER a successful BookStack snapshot.
# Publishes HEURIST_SUPPORT/Understanding_Heurist_<version>, independently of hX-alpha.
# No third-party Python modules are needed. See --help for the check-only option.
set -euo pipefail

exec /usr/bin/python3 - "$@" <<'PY'
import argparse
import fcntl
import grp
import html
import json
import os
from pathlib import Path
import re
import shutil
import stat
import subprocess
import sys
import tempfile
from urllib.parse import urlsplit

# Installation settings. The numeric prefix on a snapshot folder is a BookStack
# book ID, NOT necessarily the Heurist major version.
SNAPSHOTS = Path('/var/www/html/HEURIST/HEURIST_FILESTORE/_BOOKSTACK/daily_MD_JSon_files_snapshot')
HEURIST = Path('/var/www/html/HEURIST')
MDBOOK = Path(shutil.which('mdbook') or '/usr/local/bin/mdbook')
GROUP = 'heurist'
# BookStack file references use portable IDs; do not publish arbitrary contents
# of the files directory, or executable web files such as PHP/HTML attachments.
SAFE_EXTENSIONS = {
    '.png', '.jpg', '.jpeg', '.gif', '.webp', '.avif', '.bmp', '.tif', '.tiff',
    '.ico', '.pdf', '.txt', '.csv', '.tsv', '.json', '.xml', '.zip', '.gz',
    '.bz2', '.tar', '.7z', '.doc', '.docx', '.odt', '.xls', '.xlsx', '.ods',
    '.ppt', '.pptx', '.odp', '.rtf', '.mp3', '.mp4', '.ogg', '.wav', '.webm',
    '.geojson', '.kml', '.kmz', '.gpx', '.bib'
}
REF = re.compile(r'(?:\[\[|%5B%5B)(?:bsexport)(?::|%3A)'
                 r'([a-z]+)(?::|%3A)(\d+)(?:\]\]|%5D%5D)', re.I)
REFERENCE_REMAINS = re.compile(r'(?:\[\[|%5B%5B)bsexport', re.I)

def require(condition, message):
    if not condition:
        raise ValueError(message)

def entity_id(item):
    value = item.get('id')
    require(type(value) is int and value > 0, 'Missing/invalid BookStack ID')
    return value

def entity_name(item):
    title = item.get('name')
    require(isinstance(title, str) and title.strip(), 'Missing entity title')
    return ' '.join(title.split())

def markdown_title(title):
    # Escape summary labels while preserving the original title and numbering.
    return re.sub(r'([\\\[\]`*_<>])', r'\\\1', title)

def protect_html_preformatted(content):
    # Blank lines inside BookStack's raw HTML <pre> blocks can end a Markdown
    # HTML block (especially inside lists). Encode their line breaks so mdBook
    # sees one physical line; browsers decode them back to the original text.
    return re.sub(r'(<pre\b[^>]*>)(.*?)(</pre\s*>)',
                  lambda match: match.group(1)
                  + match.group(2).replace('\r\n', '\n').replace('\n', '&#10;')
                  + match.group(3), content, flags=re.I | re.S)

def items(obj, key):
    value = obj.get(key, [])
    require(isinstance(value, list) and all(isinstance(v, dict) for v in value),
            'Invalid JSON list: ' + key)
    return value

def priority(item):
    value = item.get('priority')
    require(type(value) is int, 'No numeric priority for ' + entity_name(item))
    return value

def write(path, content):
    path.write_text(content, encoding='utf-8')

def file_state(path):
    s = path.stat()
    return s.st_size, s.st_mtime_ns, s.st_ino

def select_snapshot(version, override):
    if override:
        snapshot = override.resolve(strict=True)
    else:
        # Snapshot directory names vary between BookStack export versions.
        # Identify this book from its exported metadata, then choose the
        # newest complete snapshot by the data.json timestamp.
        require(SNAPSHOTS.is_dir(), 'Missing snapshot directory: ' + str(SNAPSHOTS))
        matches = []
        version_pattern = re.compile(
            r'\b(?:Version|Vsn)[ _]*' + re.escape(version) + r'\b', re.I)
        for candidate in SNAPSHOTS.iterdir():
            if (not candidate.is_dir() or candidate.is_symlink()
                    or not (candidate / 'data.json').is_file()
                    or not (candidate / 'files').is_dir()):
                continue
            try:
                data = json.loads((candidate / 'data.json').read_text(encoding='utf-8'))
                book = data.get('book') if isinstance(data, dict) else None
                if not isinstance(book, dict):
                    continue
                title = entity_name(book)
                if ('understanding heurist' not in title.casefold()
                        or not version_pattern.search(title)):
                    continue
                matches.append((file_state(candidate / 'data.json')[1], candidate))
            except (OSError, ValueError, TypeError):
                continue
        require(matches, 'No complete Understanding Heurist snapshot found for version '
                + version + ' in ' + str(SNAPSHOTS))
        snapshot = max(matches, key=lambda item: item[0])[1]
    require((snapshot / 'data.json').is_file(), 'Missing data.json in ' + str(snapshot))
    require((snapshot / 'files').is_dir(), 'Missing files directory in ' + str(snapshot))
    return snapshot

def build_source(snapshot, project, version, excluded):
    src = project / 'src'
    src.mkdir()
    (src / 'files').mkdir()
    data_path = snapshot / 'data.json'
    original_state = file_state(data_path)
    data = json.loads(data_path.read_text(encoding='utf-8'))
    require(isinstance(data, dict) and isinstance(data.get('book'), dict),
            'data.json is not a BookStack book Portable ZIP export')
    book = data['book']
    title = entity_name(book)
    book_id = entity_id(book)

    chapters = items(book, 'chapters')
    direct_pages = items(book, 'pages')
    all_pages = direct_pages + [page for ch in chapters for page in items(ch, 'pages')]
    page_ids = [entity_id(page) for page in all_pages]
    require(page_ids and len(set(page_ids)) == len(page_ids),
            'No pages or duplicate page IDs in JSON')
    require(excluded <= set(page_ids), 'Unknown excluded page IDs: ' + str(excluded - set(page_ids)))

    # Cross-check the separate Markdown exports, but use data.json as the
    # authority. Older snapshots can retain exports for deleted pages.
    # Aggregate book/chapter Markdown files repeat their pages' contents.
    notice = []
    md_paths = list(snapshot.glob('*.page.md'))
    md_ids = []
    for path in md_paths:
        match = re.match(r'^(\d+)_', path.name)
        require(match is not None, 'Unrecognised page export name: ' + path.name)
        md_ids.append(int(match.group(1)))
    require(set(page_ids) <= set(md_ids),
            'Missing individual .page.md exports for JSON page IDs: '
            + str(sorted(set(page_ids) - set(md_ids))))
    stale = sorted(set(md_ids) - set(page_ids))
    if stale:
        notice.append('Ignoring Markdown exports absent from data.json: ' + str(stale))
    if len(md_ids) != len(set(md_ids)):
        notice.append('Duplicate Markdown page exports ignored; using data.json')

    pages = [page for page in all_pages if entity_id(page) not in excluded]
    require(pages, 'No pages selected for publication')
    refs = {('book', book_id): 'index.html'}
    for ch in chapters:
        key = ('chapter', entity_id(ch))
        require(key not in refs, 'Duplicate chapter ID')
        refs[key] = f'chapter-{key[1]}.html'
    for page in pages:
        i = entity_id(page)
        refs[('page', i)] = f'page-{i}.html'

    # Resolve assets from the portable export metadata, not from filenames
    # embedded in ordinary Markdown (which may refer to the live BookStack).
    asset_metadata = {}
    for page in pages:
        for kind, field in [('image', 'images'), ('attachment', 'attachments')]:
            for asset in items(page, field):
                key = (kind, entity_id(asset))
                previous = asset_metadata.get(key)
                require(previous is None or
                        (previous.get('file'), previous.get('link')) ==
                        (asset.get('file'), asset.get('link')),
                        'Conflicting asset metadata: ' + str(key))
                asset_metadata[key] = asset

    copied = {}
    used_states = {}
    def add_asset(key, asset):
        if key in copied:
            return copied[key]
        filename = asset.get('file')
        if not filename:
            link = asset.get('link')
            require(key[0] == 'attachment' and isinstance(link, str)
                    and urlsplit(link).scheme.lower() in ('https', 'http'),
                    'Missing or unsafe asset reference: ' + str(key))
            require(not re.search(r'[\s<>"\']', link), 'Unsafe attachment URL: ' + str(key))
            # Escape HTML metacharacters; Markdown also accepts these entities.
            copied[key] = html.escape(link, quote=True)
            return copied[key]
        require(isinstance(filename, str) and Path(filename).name == filename
                and filename not in ('.', '..') and '\\' not in filename,
                'Invalid asset filename: ' + str(filename))
        source = snapshot / 'files' / filename
        require(source.is_file() and not source.is_symlink(),
                'Missing or symbolic-link asset: ' + str(source))
        require(not source.stat().st_mode & 0o002,
                'World-writable referenced asset: ' + str(source))
        ext = source.suffix.lower()
        require(ext in SAFE_EXTENSIONS, 'Unapproved attachment extension: '
                + filename + ' (review SAFE_EXTENSIONS)')
        destination = f'files/{key[0]}-{key[1]}{ext}'
        before = file_state(source)
        shutil.copyfile(source, src / destination)
        require(file_state(source) == before, 'Asset changed during copy: ' + filename)
        used_states[source] = before
        copied[key] = destination
        return destination

    # Include every declared asset of a selected page, even if not linked.
    for key, asset in asset_metadata.items():
        add_asset(key, asset)
    refs.update(copied)

    def convert(content, label, raw_html=False):
        require(isinstance(content, str), 'Invalid content for ' + label)
        def replace(match):
            key = (match.group(1).lower(), int(match.group(2)))
            require(key in refs, f'{label}: unresolved reference {match.group(0)}')
            return refs[key]
        result = REF.sub(replace, content)
        require(not REFERENCE_REMAINS.search(result), label + ': unknown portable reference syntax')
        # Some links (such as links to a different book) cannot be resolved from
        # this snapshot. Report them rather than guessing their destination.
        if re.search(r'https?://docs\.heuristref\.net/(?:books/|link/|uploads/|attachments/)',
                     result, re.I):
            notice.append(label + ': contains a link to the live BookStack site')
        return protect_html_preformatted(result) if raw_html else result

    # Use the portable JSON content, whose asset and entity references are
    # remappable. WYSIWYG pages use their stored HTML (including image sizes,
    # anchors and tables); Markdown-editor pages use their original Markdown.
    for page in pages:
        i = entity_id(page)
        label = entity_name(page)
        markdown = page.get('markdown') or ''
        content = markdown if markdown.strip() else page.get('html', '')
        require(isinstance(content, str), 'Invalid content: ' + label)
        write(src / f'page-{i}.md',
              '# ' + markdown_title(label) + '\n\n'
              + convert(content, label, raw_html=not markdown.strip()) + '\n')

    def page_link(page):
        return f'[{markdown_title(entity_name(page))}](page-{entity_id(page)}.md)'

    summary = ['# Summary', '', f'[{markdown_title(title)}](overview.md)', '']
    overview = ['# ' + markdown_title(title), '',
                convert(book.get('description_html') or '', title, raw_html=True),
                '', '## Contents', '']
    for kind, item in sorted(
            [('chapter', ch) for ch in chapters] + [('page', p) for p in direct_pages],
            key=lambda entry: (priority(entry[1]), entity_id(entry[1]))):
        if kind == 'page':
            if entity_id(item) in excluded:
                continue
            link = page_link(item)
        else:
            i = entity_id(item)
            label = entity_name(item)
            link = f'[{markdown_title(label)}](chapter-{i}.md)'
            children = sorted((p for p in items(item, 'pages') if entity_id(p) not in excluded),
                              key=lambda p: (priority(p), entity_id(p)))
            description = convert(item.get('description_html') or '', label, raw_html=True)
            listing = '\n'.join('- ' + page_link(p) for p in children)
            write(src / f'chapter-{i}.md',
                  '# ' + markdown_title(label) + '\n\n' + description + '\n\n' + listing + '\n')
        summary.append('- ' + link)
        overview.append('- ' + link)
        if kind == 'chapter':
            summary.extend('    - ' + page_link(p) for p in children)
    write(src / 'SUMMARY.md', '\n'.join(summary) + '\n')
    write(src / 'overview.md', '\n'.join(overview) + '\n')

    # A portable publication can be copied to any Heurist version directory.
    # Do NOT hard-code site-url to /h7-alpha/; ordinary links remain relative.
    write(project / 'book.toml', f'''[book]
title = {json.dumps(title, ensure_ascii=False)}
language = "en"
src = "src"

[build]
build-dir = "book"
create-missing = false

[output.html]
no-section-label = false

[output.html.search]
enable = true
''')
    require(file_state(data_path) == original_state, 'data.json changed during preparation')
    for path, state in used_states.items():
        require(file_state(path) == state, 'Asset changed during preparation: ' + str(path))
    expected = ['index.html'] + [f'page-{entity_id(p)}.html' for p in pages]
    expected += [f'chapter-{entity_id(c)}.html' for c in chapters]
    expected += [v for v in copied.values() if v.startswith('files/')]
    return title, pages, chapters, expected, notice

def apply_permissions(directory, gid):
    for base, dirs, files in os.walk(directory, followlinks=False):
        for name in dirs + files:
            path = Path(base) / name
            require(not path.is_symlink(), 'Unexpected symbolic link in generated site')
            mode = path.stat().st_mode
            require(stat.S_ISDIR(mode) or stat.S_ISREG(mode), 'Unexpected output file: ' + str(path))
            os.chown(path, 0, gid)
            path.chmod(0o2750 if stat.S_ISDIR(mode) else 0o640)
        os.chown(base, 0, gid)
        os.chmod(base, 0o2750)

def main():
    parser = argparse.ArgumentParser(prog='publish_UnderstandingHeurist.sh',
                                     description='Publish Understanding Heurist from BookStack')
    parser.add_argument('version', help='Heurist major version, e.g. 7')
    parser.add_argument('--check', action='store_true',
                        help='Build and validate in a temporary directory, without publishing')
    parser.add_argument('--snapshot', type=Path, help='Override the snapshot directory')
    parser.add_argument('--mdbook', type=Path, default=MDBOOK,
                        help='mdBook executable (default: PATH, then /usr/local/bin/mdbook)')
    parser.add_argument('--exclude-page', type=int, action='append', default=[],
                        help='Omit a specific BookStack page ID; repeat as required')
    args = parser.parse_args()
    require(re.fullmatch(r'[1-9][0-9]*', args.version), 'Invalid major version')
    snapshot = select_snapshot(args.version, args.snapshot)
    mdbook = args.mdbook.resolve(strict=True)
    require(mdbook.is_file() and os.access(mdbook, os.X_OK), 'mdBook is not executable')
    support = HEURIST / 'HEURIST_SUPPORT'
    target = support / ('Understanding_Heurist_' + args.version)
    lock = None
    # A publicly served book shares its origin with Heurist. Do not publish
    # a snapshot whose contents can be replaced by any local account.
    writable = [str(path) for path in (snapshot, snapshot / 'data.json',
                                      snapshot / 'files')
                if path.exists() and path.stat().st_mode & 0o002]
    if writable:
        message = 'World-writable snapshot paths; remove other-write access: ' + ', '.join(writable)
        if args.check:
            print('WARNING: ' + message)
        else:
            raise ValueError(message)
    if not args.check:
        require(os.geteuid() == 0, 'Run publication as root, or use --check')
        require(HEURIST.is_dir(), 'Missing Heurist base directory: ' + str(HEURIST))
        require(not support.is_symlink(), 'Symbolic-link support directory: ' + str(support))
        require(not target.is_symlink() and (not target.exists() or target.is_dir()),
                'Unexpected publication destination')
        gid = grp.getgrnam(GROUP).gr_gid
        # Separate lock for each version, outside the distribution directory.
        lock = open('/run/lock/heurist-understanding-' + args.version + '.lock', 'a')
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        if not support.exists():
            support.mkdir(mode=0o2750)
            os.chown(support, 0, gid)
            support.chmod(0o2750)
        require(support.is_dir(), 'Support path is not a directory: ' + str(support))
        require(HEURIST.stat().st_dev == support.stat().st_dev,
                'Staging and support are on different filesystems')
    staging_parent = None if args.check else HEURIST
    # Keep staging OUTSIDE HEURIST_SUPPORT so its contents cannot be distributed.
    with tempfile.TemporaryDirectory(prefix='.understanding-heurist-', dir=staging_parent) as tmp:
        project = Path(tmp)
        title, pages, chapters, expected, notices = build_source(
            snapshot, project, args.version, set(args.exclude_page))

        result = subprocess.run([str(mdbook), 'build', str(project)],
                                stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
        require(result.returncode == 0, 'mdBook build failed:\n' + result.stdout)

        output = project / 'book'
        require(output.is_dir() and not output.is_symlink(), 'mdBook did not generate a book')

        search_index = output / 'searchindex.js'
        require(search_index.is_file() and search_index.stat().st_size > 0,'mdBook search index was not generated')
        
        for relative in expected:
            path = output / relative
            require(path.is_file() and not path.is_symlink() and path.stat().st_size > 0,
                    'Missing/empty generated file: ' + relative)

        # Include mdBook's own warnings in the report, if any.
        notices.extend(line for line in result.stdout.splitlines()
                       if re.search(r'\bwarn(?:ing)?\b', line, re.I))
        if args.check:
            print(f'CHECK OK: {title} ({len(pages)} pages, {len(chapters)} chapters)')
            print('Source:', snapshot)
            print('Destination would be:', target)
            for page in pages:
                print(f'  {entity_id(page)}: {entity_name(page)}')
            for notice in notices:
                print('WARNING:', notice)
            return
        apply_permissions(output, gid)

        # Recheck destination before switching. On failure of the final rename,
        # restore the previous directory. Do not share staging with packaging.
        require(not target.is_symlink() and (not target.exists() or target.is_dir()),
                'Publication destination changed during build')
        # Keep the backup outside TemporaryDirectory: a failed restoration must
        # never let context-manager cleanup delete the previous publication.
        previous = project.with_name(project.name + '-previous')
        if target.exists():
            target.rename(previous)
        try:
            output.rename(target)
        except BaseException:
            if previous.exists():
                try:
                    previous.rename(target)
                except OSError as error:
                    raise RuntimeError(f'Restore failed: {error}; old book retained at {previous}')
            raise
        # Old output will be deleted only after a successful publication.
        if previous.exists():
            shutil.rmtree(previous)
        print(f'PUBLISHED: {title} ({len(pages)} pages, {len(chapters)} chapters)')
        print('Source:', snapshot)
        print('Destination:', target)
    for notice in notices:
        print('WARNING: ' + notice, file=sys.stderr)
    if lock is not None:
        lock.close()

if __name__ == '__main__':
    try:
        main()
    except Exception as error:
        print('[ERROR] publish_UnderstandingHeurist: ' + str(error), file=sys.stderr)
        sys.exit(1)
PY
