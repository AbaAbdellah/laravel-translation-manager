# Release checklist

## 2.1.1 release candidate

- Check the MySQL and PostgreSQL service jobs as well as the SQLite compatibility matrix. Confirm worker retries on the production queue driver and ensure its cache supports distributed locks.
- Test activation with separate view, edit and translation roles. Verify the tenant, backup directory and output directory in two independent tenants.
- Rehearse the upgrade on a copy of an existing 2.1.0 database. Verify that a repeated scan, hydration and export preserve both manual and file-only entries.
- Confirm the package resolves from the registry after tagging. CI's local path repository only validates the checkout.

## Publication

- Verify the entire GitHub Actions matrix, including fresh Laravel 12 and 13 installations with Filament 4 and 5.
- Review Composer security advisories and run a secret scan across Git history. Review existing tags, release assets and Actions logs before changing repository visibility.
- Check the package in a test host with the intended Filament roles, real queue driver and supported database engine.
- Document dependency compatibility and any migration, queue or permission changes in the release notes. Use semantic versioning and keep existing tags pointing to their original commits.
- Confirm that the repository can be read anonymously before submitting its URL to Packagist. Configure automatic updates and verify that Packagist lists the new tag.
- Install that version with Composer from an anonymous, fresh Laravel application and follow the installation guide. Check that the README, MIT license and issue tracker are reachable from the package listing.
