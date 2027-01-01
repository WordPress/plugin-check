[Back to overview](./README.md)

# wp plugin check

Runs plugin check.

## OPTIONS
```
<plugin>
: The plugin to check. Accepts an installed plugin slug or basename (e.g. `akismet` or
`akismet/akismet.php`), a path to a plugin directory, or a URL to a plugin ZIP file.
A directory path lets you check plugins outside `wp-content/plugins`, such as a must-use
plugin in its own directory. The directory must contain a top-level PHP file with a
`Plugin Name` header. Single-file must-use plugins need to be moved into a directory first.

[--checks=<checks>]
: Only runs checks provided as an argument in comma-separated values, e.g. i18n_usage, late_escaping. Otherwise runs all checks.

[--exclude-checks=<checks>]
: Exclude checks provided as an argument in comma-separated values, e.g. i18n_usage, late_escaping.
Applies after evaluating `--checks`.

[--ignore-codes=<codes>]
: Ignore result codes provided as an argument in comma-separated values, e.g. missing_composer_json_file.
Result codes are individual findings emitted by checks. They are different from check slugs used with
`--checks` and `--exclude-checks`.
Use an output format such as `--format=json` or `--format=csv` to inspect result codes.
For example: `wp plugin check akismet --format=csv --fields=code,message`.

[--format=<format>]
: Format to display the results. Options are table, csv, json, ctrf, strict-table, strict-csv, strict-json, and strict-ctrf. The default will be a table.
---
default: table
options:
  - table
  - csv
  - json
  - ctrf
  - strict-table
  - strict-csv
  - strict-json
  - strict-ctrf
---

[--categories=<categories>]
: Limit displayed results to include only specific categories Checks.

[--fields=<fields>]
: Limit displayed results to a subset of fields provided.

[--ignore-warnings]
: Limit displayed results to exclude warnings.

[--ignore-errors]
: Limit displayed results to exclude errors.

[--include-experimental]
: Include experimental checks.

[--exclude-directories=<directories>]
: Additional directories to exclude from checks.
By default, `.git`, `vendor`, `vendor_prefixed`, `vendor-prefixed` and `node_modules` directories are excluded.
This only excludes files from file-based scans. It does not suppress plugin-level findings such as
missing_composer_json_file; use `--ignore-codes` for specific result codes.

[--exclude-files=<files>]
: Additional files to exclude from checks.
This only excludes files from file-based scans. It does not suppress plugin-level findings such as
missing_composer_json_file; use `--ignore-codes` for specific result codes.

[--use-pcpignore]
: Apply custom file and directory exclusions from a `.pcpignore` file in the plugin root.
Each non-empty, non-comment line is a path anchored to that root (not matched at any depth), so `docs/`
only excludes a top-level `docs` directory, not a `docs` directory nested elsewhere. A trailing slash
excludes a directory; all other entries exclude files. Entries may include `*` and `?` wildcards, e.g.
`*.map`. Single-file plugins are not supported, since they have no dedicated plugin directory to hold a
`.pcpignore` file. This option is disabled by default and is intended for local and CI scans.
WordPress.org scans must not use this option.

[--use-distignore]
: Exclude the files and directories listed in a `.distignore` file in the plugin root, i.e. those that
`wp dist-archive` leaves out of the production zip. Entries are read close to how `wp dist-archive` reads
them: a pattern containing a slash (other than a trailing one) is anchored to the plugin root, a pattern
without one matches at any depth, a trailing slash matches directories only, `*` and `?` do not match a
slash, `**` matches any number of directories, and a leading `!` re-includes a path, including a file
inside an excluded directory. The last matching pattern wins. Known differences from `wp dist-archive`,
all of which make the scan check more files rather than fewer: matching is case-sensitive, a pattern
containing a slash is matched from the plugin root only, only the `.distignore` file in the plugin root
is read, and bracket expressions such as `*.[oa]` and backslash escapes such as `\#` are not supported
and only match literally. Single-file plugins are not supported. This option is disabled by default and
is intended for local and CI scans. WordPress.org scans must not use this option.

In the Admin screen, the single "Use custom exclusions" option applies both of these files: the
`.pcpignore` and the `.distignore` exclusions, whichever the plugin has. When it has both, a file
excluded by either is skipped.

[--severity=<severity>]
: Severity level.

[--error-severity=<error-severity>]
: Error severity level.

[--warning-severity=<warning-severity>]
: Warning severity level.

[--include-low-severity-errors]
: Include errors with lower severity than the threshold as other type.

[--include-low-severity-warnings]
: Include warnings with lower severity than the threshold as other type.

[--slug=<slug>]
: Slug to override the default. When a directory path is given, the default is the directory
name. When a ZIP URL is given, the default is the file name without `.zip`.

[--mode=<mode>]
: Mode to run the checks in. Options are 'new' (default) or 'update'.
---
default: new
options:
  - new
  - update
---

[--ai]
: Enable AI-based analysis to detect false positives in check results. Requires WordPress 7.0+ and active AI connectors.

[--ai-model=<model>]
: AI model preference for analysis (e.g., 'openai::gpt-4o' or 'anthropic::claude-3-5-sonnet-20241022'). Requires --ai.
```
## EXAMPLES
```
wp plugin check akismet
wp plugin check akismet --checks=late_escaping
wp plugin check akismet --format=csv --fields=code,message
wp plugin check akismet --ignore-codes=missing_composer_json_file
wp plugin check akismet --format=json
wp plugin check akismet --format=ctrf
wp plugin check akismet --mode=update
wp plugin check akismet --use-pcpignore
wp plugin check akismet --use-distignore
wp plugin check akismet --ai
wp plugin check akismet --ai --ai-model=openai::gpt-4o
wp plugin check wp-content/mu-plugins/my-plugin
wp plugin check /path/to/build --slug=my-plugin
```

# wp plugin list-checks

Lists the available checks for plugins.

## OPTIONS
```
[--fields=<fields>]
: Limit displayed results to a subset of fields provided.

[--format=<format>]
: Format to display the results. Options are table, csv, and json. The default will be a table.
---
default: table
options:
  - table
  - csv
  - json
---

[--categories=<categories>]
: Limit displayed results to include only specific categories.

[--include-experimental]
: Include experimental checks.
```
## EXAMPLES
```
wp plugin list-checks
wp plugin list-checks --format=json
```

# wp plugin list-check-categories

Lists the available check categories for plugins.

## OPTIONS
```
[--fields=<fields>]
: Limit displayed results to a subset of fields provided.

[--format=<format>]
: Format to display the results. Options are table, csv, and json. The default will be a table.
---
default: table
options:
  - table
  - csv
  - json
---
```
## EXAMPLES
```
wp plugin list-check-categories
wp plugin list-check-categories --format=json
```
