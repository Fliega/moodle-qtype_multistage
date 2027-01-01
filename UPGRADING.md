# Upgrading

Notes for administrators and developers who move between versions of Multistage.

## General procedure

1. Read the entries in [CHANGELOG.md](CHANGELOG.md) between the installed and the new version.
2. Back up the database and the Moodle data directory.
3. Replace the plugin folder with the new version. Do not copy it over the old folder, because removed files would stay.
4. Run *Site administration > Notifications*, or `php admin/cli/upgrade.php`.

Changes that need action, and changes to an API or the database, are listed here by version from now on. Earlier ones are
described in the changelog.

## 1.1.2

Marks that are stored stay as they are. Regrade a quiz if its scenario carries answers forward and students typed numbers such as
`0,125`, `.5 A`, `3x10^4` or `1.234,5`, or left such a stage empty: the later stages were marked with a wrong value. The regrade can
lower a mark too, when an empty stage had made 0 the right answer. Use *Dry run* in the quiz report *Grades* first to see the changes.
