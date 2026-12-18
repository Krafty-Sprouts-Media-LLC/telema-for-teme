# Telema for Teme

Links each article on a [Teme](https://github.com/temecms/teme) site to its keyword in Telema, and keeps the keyword's status, address and published date up to date. It works one way: Teme tells Telema, and nothing in Telema changes an article.

## Needs

- Teme 1.24 or later, with its queue worker and scheduler running.
- A Telema site set to **Direct connection**, at an `https` address the Teme server can reach.

## Set up

1. In Telema, open the site's Settings, then Connection. Choose **Direct connection** and copy the Telema address and the project id. Press **Replace secret** and copy the secret; it's shown once.
2. Enable **Telema** in Teme's Plugins.
3. In its settings, enter the address, the project id and the secret, and agree to the address when asked.
4. Press **Check connection**.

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
