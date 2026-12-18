# Telema for Teme

Links each article on a [Teme](https://github.com/temecms/teme) site to its keyword in Telema, and keeps the keyword's status, address and published date up to date. It works one way: Teme tells Telema, and nothing in Telema changes an article.

## Needs

- Teme 1.24 or later, with its queue worker and scheduler running.
- A Telema site set to **Direct connection**, at an `https` address the Teme server can reach.

## Install

In the site's admin, as someone who may manage plugins:

1. Open **Plugins › Add plugin** and choose **Git**.
2. Enter `https://github.com/Krafty-Sprouts-Media-LLC/telema-for-teme`, the package name `krafty-sprouts/telema-for-teme` and the version `^1.0`. The repository is public, so it needs no key.
3. Wait for the request to finish. The plugin then shows as installed, not enabled.
4. Enable **Telema** and agree to what it asks for. It names a host, `telema.invalid`: a placeholder Teme requires, which can never be a real address. The only host it reaches is the one you agree to in its settings.

The site's `installer` service carries the request out; see Teme's guide, *Plugins and themes installed from the admin*. Back up first on a site that matters. A new release installs from the plugin's row in **Plugins**.

## Connect it

1. In Telema, open the site's Settings, then Connection. Choose **Direct connection** and copy the Telema address and the project id. Press **Replace secret** and copy the secret; it's shown once. Each Teme site needs a Telema site of its own.
2. In the plugin's settings, enter the address, the project id and the secret, and agree to the address when asked.
3. Press **Check connection**. It names the Telema site it reached.

A Telema site that WordPress is still connected to must stay on the WordPress plugin until the Teme site has replaced it.

## What it does

| In Teme | The keyword in Telema |
|---|---|
| A draft whose title matches exactly one keyword | is linked, and moves to In Progress |
| Sent for review | Pending, within five minutes |
| Scheduled | Scheduled |
| Published | Published, with the address and date |
| Returned to draft, or unpublished | In Progress |
| Deleted for good | is unlinked, and keeps its status |

The **Telema** panel in the editor shows the article's keyword and links or unlinks it by hand. If Telema is away, changes wait and go through when it's back.

**Link existing articles** links what is already published. Teme can't yet say when an older article was published, so Telema dates those with the day they were linked.

[docs/design.md](docs/design.md) says how it works and why.

## Problems

| What you see | What to do |
|---|---|
| "Telema refused the project id or secret" | Press Replace secret in Telema and save the new one in the plugin's settings. What waited is then sent. |
| "The address answered, but it isn't Telema" | Enter Telema's own address, without anything after the host. |
| Nothing is sent | Check that the site's queue worker and scheduler run, under **Tools › Status**. |
| A draft isn't linked | Its title must match exactly one keyword not linked yet. Link it by hand in the editor's Telema panel. |

Report anything else as an [issue](https://github.com/Krafty-Sprouts-Media-LLC/telema-for-teme/issues).

## Licence

GPL-2.0-or-later.
