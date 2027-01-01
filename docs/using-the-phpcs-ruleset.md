[Back to overview](./README.md)

# Using the PHPCS Ruleset in Another Project

A project can run the Plugin Check PHPCS rules from its own ruleset by referencing two files by path.

## Requirements

- [WordPress Coding Standards](https://github.com/WordPress/WordPress-Coding-Standards) (WPCS) 3.x must be installed and registered in PHPCS `installed_paths`, as the ruleset uses `WordPress.*` sniffs.
- The Plugin Check sniffs do not need to be in `installed_paths`.

## Usage

Add both references, in this order, adjusting the path to where Plugin Check is installed:

```xml
<rule ref="./vendor/wpackagist-plugin/plugin-check/vendor/plugin-check/phpcs-sniffs/PluginCheck/ruleset.xml"/>
<rule ref="./vendor/wpackagist-plugin/plugin-check/phpcs-rulesets/plugin-check.ruleset.xml"/>
```

## Order Matters

`PluginCheck/ruleset.xml` must come first. `plugin-check.ruleset.xml` refers to sniffs by name, such as `PluginCheck.CodeAnalysis.Heredoc`, and PHPCS only resolves those names after it has processed the `PluginCheck` ruleset directory.

Reversing the order, or referencing only `plugin-check.ruleset.xml`, fails with:

```
ERROR: Referenced sniff "PluginCheck.CodeAnalysis.Heredoc" does not exist.
```
