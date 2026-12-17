# Release checklist

- Verify the entire GitHub Actions matrix, including the fresh Laravel 12 installation.
- Review Composer security advisories and run a secret scan across Git history. Review existing tags, release assets and Actions logs before changing repository visibility.
- Check the package in a test host with the intended Filament roles, real queue driver and supported database engine.
- Document the migration, queue defaults, permissions and Laravel 12 requirement in the release notes. Use a new major version for the compatibility changes and keep existing tags pointing to their original commits.
- Confirm that the repository can be read anonymously before submitting its URL to Packagist. Configure automatic updates and verify that Packagist lists the new tag.
- Install that version with Composer from an anonymous, fresh Laravel application and follow the installation guide. Check that the README, MIT license and issue tracker are reachable from the package listing.
