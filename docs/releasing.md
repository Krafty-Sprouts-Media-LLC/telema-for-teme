# Releasing

1. Set the new `version` in `teme-plugin.json`, and date its heading in `CHANGELOG.md`.
2. Push `main` and wait for the tests to pass.
3. Tag it `vX.Y.Z` and push the tag. Never move or change a tag: Teme's directory records each release's checksum once.

## Teme's directory

Listing the plugin in [temecms/directory](https://github.com/temecms/directory) shows it under **Plugins › Add plugin** on every Teme site, and on temecms.com. It's public, and only needed once:

1. Have a tagged release.
2. Open a pull request there, from a branch and not a fork, that adds `listings/krafty-sprouts/telema-for-teme.json`:

   ```json
   {
       "repository": "https://github.com/Krafty-Sprouts-Media-LLC/telema-for-teme",
       "kind": "plugin",
       "categories": ["integrations"],
       "picked": false
   }
   ```

3. Its checks comment on the pull request. Fix what they report with a new tag.
4. A maintainer reviews the first listing and merges it.

Later releases are picked up from their tags. One that asks for a new capability or host waits for a maintainer.
