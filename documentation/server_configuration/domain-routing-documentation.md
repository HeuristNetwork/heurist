# Connect a domain to a Heurist website

**Administrator’s guide · Heurist 7 · Apache 2.4 · 22 December 2026**

A visitor opens **https://collections.example.org/** and sees the public website in the Heurist database **Museum_Collections**. The project address stays in the browser. The same server can continue to serve its main Heurist installation and other project websites.

Only the move from HTTP to HTTPS needs a browser redirect. Once the HTTPS request reaches Heurist, the router looks up the hostname in `domainWebsites.json` and opens the corresponding website internally.

## 1. Add a domain to an existing service

If another project domain already works on this server, use its configuration as a model. Compare a working **project** host with the new one. The main Heurist host may deliberately send visitors to Startup.

1. Open the intended website while signed out. Record its database name, website record ID if required, and a distinctive heading to look for after the change.
2. Arrange DNS, Apache host recognition and certificate coverage for every public name. See sections 2–4.
3. Locate the active mapping file and make a backup. Add the following member **inside the existing `domains` object**. Put a comma between adjacent members. Keep the existing entries and the other sections.

```json
"collections.example.org": { "db": "Museum_Collections", "version": "heurist" }
```

4. Validate and install the edited file using section 6. Reload Apache only if its configuration changed.
5. Check the home page, a deep link and an existing project domain using section 7. A successful HTTP status alone cannot tell you which database opened.

> **For a database with several websites**, add a numeric `website` property to the domain entry. For example, use `"website": 220687` only if that is the record ID of the desired website in that database. Section 5 explains how this changes numeric URLs.

## 2. Gather the details and arrange DNS

| Obtain from | What to record | Example |
|---|---|---|
| Project owner | All names visitors should be able to use | `collections.example.org` and optionally `www.collections.example.org` |
| Heurist administrator | Exact database name as used by Heurist | `Museum_Collections`, omitting the MySQL prefix `hdb_` |
| Website editor | Public URL, website record ID and one working page ID | Copy the values of `db`, `website` and `pageid` from a working parameterised URL where present |
| Server administrator | Public endpoint, Apache document root, router and production code path | `/var/www/html/index.php` and `/var/www/html/heurist/index.php` in the layout below |
| DNS or network administrator | Existing records, TTL, address or target hostname, proxy and certificate owner | `192.0.2.25` is a documentation address. Replace it throughout. |

On a server supporting the usual Heurist query parameters, check a URL such as `https://heurist.example.org/heurist/?db=Museum_Collections&website=0`. Use the actual service URL. For a particular website, substitute its website record ID for zero. Verify access in a private window. If the site requires a login, check publication and anonymous access with the editor before changing DNS. The domain mapping grants no permissions.

### Point each hostname at the service

Ask the DNS administrator to create an **A** record for the public IPv4 address and an **AAAA** record only if the service also works over IPv6. Alternatively, a subdomain can have a **CNAME** pointing to the service hostname. Use one of these alternatives for a given name. An ordinary CNAME cannot coexist with other records at that name and is unsuitable at a zone apex.

```text
collections.example.org.      3600 IN A     192.0.2.25
www.collections.example.org.  3600 IN CNAME collections.example.org.
```

These are zone-file examples. A DNS control panel may expect just the relative name. DNS carries no URL path, database name or protocol. A CNAME still sends the visitor's original hostname to the web service. Include both names in the certificate and in Apache. Include both in JSON if both should remain visible.

For a migration, record the old values and reduce the TTL at least one old TTL before cutover if possible. Prepare and test the new endpoint first. Keep the old site available while cached records expire. For a new name, coordinate DNS activation with certificate validation.

```bash
dig +short collections.example.org A
dig +short collections.example.org AAAA
dig +short www.collections.example.org CNAME
```

If a proxy or load balancer terminates HTTPS, configure the public names and certificates there. Forward the original Host header to the correct backend, preserve the path and query string, and configure the application to recognise the public HTTPS scheme through the trusted proxy. Apply the HTTP upgrade once at the public edge. Check that shared caches distinguish hostnames.

## 3. Identify the router and the active JSON file

The examples use Rocky Linux or AlmaLinux with Apache `httpd`. On Debian or Ubuntu use `apache2ctl`, the `apache2` service and the locally enabled sites. Run the server commands with administrative privileges. For an existing installation, start with read-only checks.

```bash
sudo httpd -S
sudo httpd -M | grep -E 'rewrite|ssl|alias|dir|proxy_fcgi'
sudo grep -RniE 'Server(Name|Alias)|DocumentRoot|DirectoryIndex|RewriteRule|Redirect|FallbackResource' \
    /etc/httpd/conf /etc/httpd/conf.d

root=/var/www/html
ls -ld "$root"/{index.php,heurist,HEURIST}
readlink -f "$root/heurist/index.php"
sudo grep -nE 'RequestRouter|mapping_file|domainWebsites|default_version|detectDb' \
    "$root/index.php" "$root/heurist/index.php" \
    "$root/heurist/hserv/controller/RequestRouter.php"
sudo ls -l "$root/HEURIST/domainWebsites.json" "$root/domainWebsites.json"
```

One missing JSON candidate is normal. Check the HTTPS virtual host selected for the project name. Apache's `DocumentRoot` is the directory corresponding to the public URL `/`. The Heurist source tree may be one or more levels below it, or reachable through a symbolic link.

| Component | Example in the shared-root layout | Purpose |
|---|---|---|
| Document root | `/var/www/html` | Serves the host and contains the root entry point |
| Root entry point | `/var/www/html/index.php` | Calls the full request router |
| Production entry point | `/var/www/html/heurist/index.php` | Runs the selected Heurist installation |
| Preferred mapping | `/var/www/html/HEURIST/domainWebsites.json` | Shared host and alias definitions |
| Fallback mapping | `/var/www/html/domainWebsites.json` | Alternative location when the preferred file is absent |

**Check the calling code first.** An explicit `mapping_file` overrides the router's default search. The September 2026 router checks `DOCUMENT_ROOT/HEURIST/domainWebsites.json` first, then `DOCUMENT_ROOT/domainWebsites.json`. If the root itself is `/var/www/html/HEURIST`, recalculate both paths. Do not create a second copy to make a mapping take effect. An extra preferred file can hide all the entries in the fallback file.

The saved version-level `index.php` uses `dirname(__DIR__) . '/domainWebsites.json'` when reached directly. Its `detectDb()` fallback supplies the database alone in the code reviewed. A request can therefore find the right database and still miss the chosen website. Ensure the project goes through the **root router**. If the root entry point is absent, install the matching Heurist server routing files before using this example.

## 4. Configure Apache and HTTPS

### Choose the appropriate virtual host

If an existing project virtual host already passes requests to the router, add the new name to its `ServerAlias` list and extend certificate coverage before enabling it. Check the port 80 redirect separately. A fixed redirect to the first project's name will send every alias there.

**Huma-Num example.** The saved `vhost_heurist.conf` redirects HTTP to `heurist.huma-num.fr` and sends a bare HTTPS `/` to `/heurist/startup/`. Adding a project as a simple alias there would lose the project hostname on HTTP or bypass the router on HTTPS. Keep those rules confined to the main host. Use a project virtual host like the one below when those rules are in force.

### Obtain the certificate

Use the hosting provider's certificate service or an existing ACME client. Every hostname needs a valid certificate even if it immediately redirects elsewhere. Check existing certificates before requesting another.

```bash
sudo certbot certificates
```

For a new host using Certbot HTTP validation, start with a port 80 host that serves the challenge directory. Enable it **before** referencing any new certificate files. In this example the existing web root already allows access to static files.

```apache
<VirtualHost *:80>
    ServerName collections.example.org
    DocumentRoot "/var/www/html"
</VirtualHost>
```

Place the block in an included file such as `/etc/httpd/conf.d/collections.conf`. Run the syntax check and reload below. Check that public DNS points here, port 80 is reachable and `/.well-known/acme-challenge/` serves real files without authentication or interception by Heurist. If DNS still points to an old service, consider DNS validation through your provider.

```bash
sudo httpd -t && sudo systemctl reload httpd
sudo certbot certonly --webroot -w /var/www/html -d collections.example.org
sudo certbot certificates
```

For a second name on the same certificate include another `-d` argument after arranging DNS and validation for it. Use the actual paths printed by Certbot, including any numeric suffix on the certificate directory. The `certonly` command leaves Apache configuration to the administrator.

### Serve the project through the shared router

Replace the temporary block with the pair below. This example assumes a working PHP handler, Apache 2.4 with mod_rewrite and mod_ssl, and a root `index.php` that runs the Heurist router. Retain the installation's access restrictions and TLS policy. Reuse existing equivalent routing rules if present.

```apache
<VirtualHost *:80>
    ServerName collections.example.org
    DocumentRoot "/var/www/html"

    # Leave webroot validation available for certificate renewal.
    RewriteEngine On
    RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/
    RewriteRule ^ https://collections.example.org%{REQUEST_URI} [R=302,L,NE]
</VirtualHost>

<VirtualHost *:443>
    ServerName collections.example.org
    DocumentRoot "/var/www/html"

    SSLEngine on
    SSLCertificateFile /etc/letsencrypt/live/collections.example.org/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/collections.example.org/privkey.pem

    # Send the home page to the root PHP router, even if index.html exists.
    DirectoryIndex disabled
    DirectoryIndex index.php

    <Directory "/var/www/html">
        # Only add these rules if the site has no equivalent shared rules.
        # Existing scripts, images, stylesheets and directories pass through.
        RewriteEngine On
        RewriteCond %{REQUEST_FILENAME} !-f
        RewriteCond %{REQUEST_FILENAME} !-d
        RewriteRule ^ /index.php [END]
    </Directory>

    ErrorLog /var/log/httpd/collections-error_log
    CustomLog /var/log/httpd/collections-access_log combined
</VirtualHost>
```

In this layout, `DirectoryIndex` handles the existing root directory. The internal rewrite handles a path such as `/220687/42` when no matching file or directory exists. The original query string is retained. Check for more specific directory settings, global redirects and `.htaccess` rules that might take precedence. Keep the installation's normal PHP-FPM configuration. If PHP source is displayed or downloaded, withdraw the new host immediately and correct the PHP handler.

**Protect the mapping file.** If the mapping is under the document root, prevent direct downloads on every host that can serve it. For example, put this in shared Apache configuration outside the individual virtual hosts. PHP can still read the file locally. Keep backups outside the web tree.

```apache
<Files "domainWebsites.json">
    Require all denied
</Files>
```

```bash
sudo httpd -t && sudo httpd -S && sudo systemctl reload httpd
sudo certbot renew --dry-run
```

Expect `Syntax OK` and the intended name on both ports. Inspect warnings about duplicate names and earlier wildcard aliases. Confirm automatic renewal is scheduled and the TLS service reloads renewed certificates. After testing, change `R=302` to `R=301` for a permanent HTTP upgrade and repeat the configuration check and reload.

**Two names, one website.** To retain both names, put both in JSON, add `ServerAlias www.collections.example.org` to the HTTPS host and give each name its own port 80 block with its own fixed HTTPS destination. For a single canonical address, redirect the alternate name to the preferred one on both ports. The alternate HTTPS host still requires certificate coverage. Avoid building a redirect from an unchecked Host header.

## 5. Edit domainWebsites.json

This complete, shortened example combines entries from the supplied Huma-Num configuration with the fictional collections project. **Merge changes into the active file.** Replacing it with this sample would remove other sites and aliases.

```json
{
  "domains": {
    "bnf-rem.huma-num.fr": { "db": "bnf_rem", "version": "heurist" },
    "fidovi.huma-num.fr": { "db": "fidovi", "version": "heurist" },
    "idenk.net": { "db": "IDENK", "version": "heurist" },
    "www.idenk.net": { "db": "IDENK", "version": "heurist" },
    "collections.example.org": {
      "db": "Museum_Collections",
      "version": "heurist"
    }
  },
  "dbref": {
    "IDENK": { "db": "IDENK", "website": 1 },
    "MPCE": { "db": "MPCE_Mapping_Print_Charting_Enlightenment" },
    "PAPA": {
      "db": "MPCE_Mapping_Print_Charting_Enlightenment",
      "website": 220687
    }
  },
  "reserved_paths": [
    "heurist", "h7-alpha", "h7-beta", "h7-ao", "h7-bm", "h7-ij",
    "h7-test", "startup", "matomo", "errors", "db", "api"
  ]
}
```

| Member | How to use it |
|---|---|
| `domains` | Each key is a lowercase hostname. Omit the scheme, port, path, final dot and slash. A bare name and its `www` form are separate keys. The router looks for an exact match. |
| `db` | Supply the actual Heurist database name, preserving spelling and case. A hyphen in a hostname need not appear in the database name. For example, `bnf-rem.huma-num.fr` maps to `bnf_rem`. |
| `version` | Use the directory name or link through which the router reaches the code. In this example `heurist` resolves to the production installation. Check that the corresponding `index.php` exists. A mapped version takes precedence over a version prefix in the URL in the reviewed router. |
| `website` | Optional integer. Omission or numeric zero requests the default website at the root. A positive integer selects a website record in the specified database. Avoid quoted numbers, especially `"0"`. |
| `dbref` | Short names for database references on the shared service. A reference can also select a website on supported routes. Case matters. The supplied `PAPA` and `PaPa` keys are distinct. A dedicated domain does not require a matching alias. |
| `reserved_paths` | First path components retained for server or application use. Preserve existing values and avoid clashes when naming aliases. Other installations may reserve different paths. |

In the supplied example, `idenk.net` and `www.idenk.net` both select `IDENK`. Only the separate `dbref` entry specifies website 1. To guarantee a particular website on the domain, set `website` directly on each relevant hostname.

### Select one website from a database with several

The supplied `PAPA` alias identifies website 220687. To give that website a dedicated hostname, add a member like this to `domains`. The hostname here is illustrative.

```json
"prints.example.org": {
  "db": "MPCE_Mapping_Print_Charting_Enlightenment",
  "version": "heurist",
  "website": 220687
}
```

The following paths illustrate the full root router before any custom URL substitutions. The number 42 is for illustration. Use IDs that exist in the target database.

| Requested path | Without a fixed website | With `"website": 220687` |
|---|---|---|
| `/` | Default website, parameter 0 | Website 220687 |
| `/42` | Website 42 | Page 42 of website 220687 |
| `/220687/42` | Website 220687, page 42 | Website 220687, page 42 |

A fixed website sets the starting point. Explicit query parameters and other routes can select other content. Enforce access restrictions in Heurist. Test existing bookmarks when adding or removing a fixed website.

## 6. Validate and install the change

Use the verified active path. The following commands assume Bash, Python 3 and a regular file. If the file is a symlink, edit its resolved target. If a deployment system generates it, change the maintained source and deploy through that system. Use one shell session so that the variables remain available.

```bash
map=/var/www/html/HEURIST/domainWebsites.json
map=$(realpath -e "$map")
sudo stat "$map"
work=$(mktemp -d)
sudo cat "$map" > "$work/original.json"
cp "$work/original.json" "$work/candidate.json"
vi "$work/candidate.json"
```

Stop if the original cannot be read. For a first installation with no file, confirm the expected location from the router, create a candidate with a `domains` object, an empty `dbref` object and the appropriate `reserved_paths` array, and set ownership and permissions to match a protected local configuration file readable by PHP. The replacement commands below assume an existing file.

Use UTF-8, double quotes and no comments or trailing commas. The following check detects repeated keys that many JSON parsers silently overwrite. It also checks the intended domain and flags accidental changes to other mappings. Adapt the expected values for your change. For two names, include both in `expected`.

```bash
python3 - "$work/original.json" "$work/candidate.json" <<'PY'
import json, sys

expected = {
    "collections.example.org": {"db": "Museum_Collections", "version": "heurist"}
}

def unique(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError("Duplicate key: " + key)
        result[key] = value
    return result

def read(path):
    with open(path, encoding="utf-8") as file:
        return json.load(file, object_pairs_hook=unique)

old, new = map(read, sys.argv[1:])
if not isinstance(new.get("domains"), dict):
    sys.exit("Missing domains object")
for host, entry in new["domains"].items():
    if not host or host != host.lower() or any(c in host for c in "/: "):
        sys.exit("Check hostname: " + host)
    if not isinstance(entry, dict) or not entry.get("db"):
        sys.exit("Missing database for " + host)
    site = entry.get("website", 0)
    if type(site) is not int or site < 0:
        sys.exit("Invalid website ID for " + host)
old.setdefault("domains", {}).update(expected)
if old != new:
    sys.exit("Change differs from plan. Review the diff before installing.")
print("JSON and planned mappings OK")
PY
diff -u "$work/original.json" "$work/candidate.json"
```

Continue only after the success message and a review of the diff. Differences are expected. The check cannot verify database existence, website publication or Apache configuration.

### Replace the file without exposing a partial edit

Use a private backup directory outside the web root. The following example stages the new content in the same directory as the live file, keeps the temporary file private while writing and restores ownership and mode before renaming. Choose a quiet moment and coordinate with other administrators.

```bash
backup="/var/backups/heurist/domainWebsites-$(date +%Y%m%d-%H%M%S).json"
sudo install -d -m 0700 /var/backups/heurist

install_heurist_mapping() (
    set -eu
    source_file=$1
    target=$2
    stage=$(sudo mktemp "$(dirname "$target")/.domains.XXXXXXXX")
    trap 'sudo rm -f -- "$stage"' EXIT
    sudo cp -- "$source_file" "$stage"
    sudo chown --reference="$target" "$stage"
    sudo chmod --reference="$target" "$stage"
    if command -v selinuxenabled >/dev/null && selinuxenabled; then
        sudo chcon --reference="$target" "$stage"
    fi
    sudo mv -fT -- "$stage" "$target"
)

sudo cmp "$map" "$work/original.json" &&
    sudo cp -a -- "$map" "$backup" &&
    install_heurist_mapping "$work/candidate.json" "$map" &&
    sudo cmp "$map" "$work/candidate.json" &&
    printf 'Installed. Backup saved at %s\n' "$backup"
```

If the first comparison fails, someone may have edited the live file. Start again from the current copy. Record the backup path. For custom ACLs or other special metadata, use the site's deployment tooling to preserve those settings. Verify the PHP-FPM pool user can read the file and traverse the parent directories. The account below is typical on Rocky Linux.

```bash
sudo -u apache test -r "$map" && echo "Readable by apache"
namei -l "$map"
ls -lZ "$map"
```

A JSON-only change normally takes effect on a fresh request. The reviewed router checks file modification time. If results appear stale, check the selected server, file location, timestamp and proxy caches before restarting services. Deploy the same file to every backend serving the host.

## 7. Test before and after the DNS change

Use the public endpoint's address below. The `--resolve` option directs this request to a chosen server while retaining the correct hostname for Apache and TLS. It does not change public DNS. HTTPS testing requires a valid certificate for the requested host.

```bash
host=collections.example.org
ip=192.0.2.25
curl -sS --resolve "$host:80:$ip" -D - -o /dev/null \
    "http://$host/220687/42?test=1"
curl -sS --resolve "$host:443:$ip" -D - -o /dev/null "https://$host/"
curl -sS --resolve "$host:443:$ip" "https://$host/" | head -c 1000
```

The first response should send the browser to the same host over HTTPS with the path and query preserved. The second should reach the website without a certificate error or a detour to Startup. If the HTML is an application shell, inspect the rendered page in a browser. Do not suppress certificate checks.

After DNS activation, test without overrides from outside the server network.

```bash
curl -sSL --max-redirs 6 -o /dev/null \
    -w 'HTTP %{http_code}  final URL %{url_effective}\n' "http://$host/"
for path in /HEURIST/domainWebsites.json /domainWebsites.json; do
    curl -sS -o /dev/null -w '%{http_code} %{url_effective}\n' "https://$host$path"
done
```

- [ ] In a private browser window, check the expected project title and a distinctive record or page. Confirm the address bar retains the intended name.
- [ ] Follow an internal link, reload that page directly, and test an image, a downloadable file and a search. Check for blocked HTTP resources.
- [ ] Repeat for every alias, and over IPv6 if an AAAA record exists. Confirm the certificate covers each name.
- [ ] Verify that neither mapping URL returns the JSON. Expect 403 or 404. Investigate any 200 response, including an HTML fallback.
- [ ] Verify the main Heurist Startup page, one existing project and an existing database alias. Confirm the expected restrictions on private content.

## 8. Diagnose a failure and roll back

| Symptom | First check |
|---|---|
| Works with `--resolve` only | Compare public A and AAAA answers with the tested endpoint. Check DNS caches and each load balancer backend. |
| Certificate warning or unrelated site | Check the TLS endpoint, certificate names and `httpd -S`. An unmatched name may reach the first virtual host for that address and port. |
| Address changes to the main Heurist server | Inspect the first HTTP and HTTPS responses separately. Look for an unconditional redirect, registrar forwarding or proxy redirect. |
| Welcome page or Startup opens | Check for a root redirect, `index.html` taking priority, a missing hostname key, the wrong mapping path or a proxy rewriting Host. |
| Correct database, wrong website | Check the website record ID on the domain itself. Confirm that the root router ran and that no explicit query parameter overrode the selection. |
| Home works, deep links fail | Check the internal rewrite for non-existent paths, directory overrides, real directory collisions, URL substitutions and the numeric path rules in section 5. |
| All project names stop working together | Check the shared JSON first. The reviewed loader can fall back to empty mappings on invalid JSON. Restore the last working file promptly. |
| 403 or 500 errors | Inspect Apache and PHP-FPM logs, directory traversal permissions, SELinux labels and the production code link. Avoid broad permission changes. |
| Redirect loop | Inspect each Location header. Check whether a proxy and backend disagree about HTTPS or two hosts redirect to one another. |

```bash
sudo tail -n 60 /var/log/httpd/collections-error_log
sudo tail -n 30 /var/log/httpd/collections-access_log
sudo journalctl -u httpd --since '15 minutes ago' --no-pager
```

Use the relevant virtual host's actual log names. For the saved Huma-Num main host these are `heurist-error_log` and `heurist-access_log`. A missing project access-log entry suggests the request reached another host or stopped upstream.

### Restore the previous service

1. Check for intervening edits. If only your new entry needs undoing, remove it from a fresh copy and validate that change. If the whole file needs restoring and no later work will be lost, use the same shell and function from section 6.

```bash
sudo test -s "$backup" &&
    sudo cmp "$map" "$work/candidate.json" &&
    install_heurist_mapping "$backup" "$map" &&
    sudo cmp "$backup" "$map" && echo "Previous mapping restored"
```

2. Restore any changed Apache blocks from the previous configuration, or disable only the newly added project host. Run `sudo httpd -t && sudo systemctl reload httpd`. Restore proxy settings if changed.
3. If DNS was moved, reinstate its recorded values and allow caches to expire. Keep valid certificates at endpoints still receiving traffic. Retest the original site, main service and another mapped domain.
4. Record the change date, hostnames, target database, website ID, active mapping path, certificate renewal owner and test results. Remove private working copies when no longer needed.

## Implementation notes and references

The mapping examples come from the supplied `domainWebsites.json` screenshot. Routing behaviour was checked against saved copies of `hserv/controller/RequestRouter.php` (18 September 2026) and the version-level `index.php` (24 September 2026). The main-host example comes from `vhost_heurist.conf` (7 November 2026). These are snapshots. Confirm the installed paths and overrides locally, particularly after upgrades. The Apache blocks are configuration examples and have not been run on the production server.

- [Heurist source tree, h7dev](https://github.com/HeuristNetwork/heurist/tree/h7dev) · compare the installed router and entry points.
- [Apache name-based virtual hosts](https://httpd.apache.org/docs/2.4/vhosts/name-based.html) · host selection and aliases.
- [Apache directory handling](https://httpd.apache.org/docs/2.4/mod/mod_dir.html) and [rewrite rules](https://httpd.apache.org/docs/2.4/mod/mod_rewrite.html) · home pages and internal routing.
- [Apache TLS configuration](https://httpd.apache.org/docs/2.4/mod/mod_ssl.html) · certificate directives.
- [Let’s Encrypt challenge types](https://letsencrypt.org/docs/challenge-types/) and [Certbot usage](https://eff-certbot.readthedocs.io/en/stable/using.html) · certificate issuance and renewal.
