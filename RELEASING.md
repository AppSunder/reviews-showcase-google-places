# Releasing

A release is a tag on `main`. The tag builds the zip; nothing is built by hand.

## Before tagging

- [ ] Set the new version in `grw.php` (the `Version` header and `RSGP_VERSION`) and in `readme.txt` (`Stable tag`).
- [ ] Add a `= X.Y.Z =` entry under `== Changelog ==` in `readme.txt`.
- [ ] Read the privacy text in `readme.txt` (features list, the GDPR answer and External services) against what the code does with the default "Store images on this site" setting.
- [ ] If WordPress has had a release, test on it and update `Tested up to`.
- [ ] Merge through a pull request with every check green.
- [ ] `scripts/build-zip` runs clean on `main`.
- [ ] Install that zip on one real site (backup first) and run `scripts/smoke-live` on it before and after.
- [ ] CI's "Upgrade from release" jobs install an earlier release zip, replace its files with this code and compare the widgets. Check they cover the release your sites run.

## Tag

    git tag vX.Y.Z
    git push origin vX.Y.Z

The Release workflow runs every check, builds the zip, runs Plugin Check with nothing ignored, and attaches the zip and its checksum to a GitHub release. Then add that version and checksum to `RELEASE_SHA256` in `scripts/ci` and to the upgrade matrix in `.github/workflows/ci.yml`. If it fails, delete the tag, fix on `main` and tag again.

## wordpress.org

The first release is a manual submission of the zip. After approval, the Release workflow also publishes each tag there with `scripts/publish-wporg`: `trunk/` and `assets/` become the release and `.wordpress-org/`, and `trunk/` is copied to `tags/X.Y.Z/`. A version that is already there is refused.

That job is off until it is set up, once, in the GitHub repository settings:

- [ ] Environments: create `wordpress-org`, with the people who may approve a release as required reviewers, and the secrets `SVN_USERNAME` and `SVN_PASSWORD` (the SVN password of the wordpress.org profile, not the account password).
- [ ] Variables: set `WPORG_PUBLISH` to `true`.

After each release, install the published plugin on a throwaway site and run `scripts/smoke-live` against it.

## Rolling back

Keep the zip of the previous release (it stays on its GitHub release).

**To the previous version of this plugin:** back up, upload the older zip and choose to replace the installed one, then run `scripts/smoke-live`. Settings, widgets and reviews are kept. This is only safe while `RSGP_SCHEMA_VERSION` is the same in both: if a release changes it or the stored data, say so in its changelog, and roll back by restoring the backup.

**From 1.3.0 or later to 1.2.x:** safe, but not a full undo. 1.3.0 copied the reviews to new tables and left the old ones as they were, so 1.2.x shows the reviews of the day of the update. If the old tables were removed under Settings, Advance, restore the backup instead. Updating again does not repeat the copy: the 1.3.0 tables are used as they were left. A site that started on 1.3.0 or later has no old tables: after going back, use Settings, Advance, Create tables and connect each place again. Only the few reviews Google returns come back.

**From 1.4.0 or later to 1.3.2 or earlier:** the name and folder changed in 1.4.0, so the older zip installs as a second plugin. Install it without activating it, deactivate this one, activate the older one, run `scripts/smoke-live`. Settings, widgets and reviews are kept. A block added to a page with 1.4.0 or later carries the new name and does not show in the older version.

**To the original plugin (widget-google-reviews):**

1. If it has been deleted, install it first, without activating it.
2. Deactivate this plugin. This hands the widgets back to the original.
3. Activate the original and run `scripts/smoke-live`.

The order matters: deactivating this plugin while the original is not installed leaves the widgets where only this plugin finds them. Settings changed since the switch do not travel back.
