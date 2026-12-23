# Release process

`VERSION` requests a release when changed on `main`. Keep it unchanged until the owner approves publication of the completed work. Use a numeric `X.Y.Z` value. Composer derives the package version from the immutable Git tag.

1. Run the [local checks](CONTRIBUTING.md). Use stable dependencies for the generator and its output. Verify the SDK installs on its own.
2. Update the usage guides, migration notes, measured results, roadmap and change log. Review the diff and the exact code used in the benchmark.
3. For an approved release, include `VERSION` in the pull request. Confirm CI on the current head before merging.
4. The [release workflow](.github/workflows/release.yml) validates the source, runs PHPUnit and audits dependencies. It creates the immutable tag and GitHub Release. Never move an existing tag.
5. Verify the tag points at the integrated commit and the release is public. Check that the [Packagist package](https://packagist.org/packages/sdk-generator/sdk-generator) resolves to the same commit. The final workflow step installs that version into a clean Composer project, generates the multi-file Accounts package through the installed binary and runs the consumer checks with its own dependencies.

Publishing the generator leaves previously published SDKs unchanged. Release each SDK separately after its consumer migration has been reviewed.
