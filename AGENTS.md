# Package releases

- Every package update must have a higher version than the previous release. Bump the patch version for compatible fixes, the minor version for compatible features, or the major version for breaking changes.
- Use an annotated Git tag to version the package and leave the Composer manifest's `version` field unset. Check the remote tags before choosing a version. Tag the tested release commit and never reuse an existing tag.
- When publishing, update the README to require the new release as its minimum supported install version. Verify the tag is available on the remote before directing users to install it.
- For every feature release, include the exact commands to remove the previous package and install the new version in the consuming Laravel application. Include any required namespace, alias, or configuration migration and preserve the application's tester settings.
