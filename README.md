# Telema for Teme

Telema for Teme links each article on your site to the keyword it was written for, and keeps that keyword's status up to date in Telema. Write, schedule and publish in Teme as usual: your keyword board follows along by itself.

**You need a Telema workspace.** Telema is a self-hosted workspace where a team plans keywords and follows each one from To Do to Published. Without one, this plugin has nothing to connect to.

## Features

- **Links by title.** An article whose title matches one keyword is linked as soon as its draft is saved.
- **Links by hand.** A Telema panel in the editor shows the article's keyword and its status, and lets you link or unlink it.
- **Follows the article.** The keyword moves as the article is drafted, reviewed, scheduled and published.
- **Sends the address and date.** Telema shows where and when each article was published.
- **Waits out problems.** If Telema can't be reached, changes are kept and sent when it's back. Saving and publishing never wait for it.
- **Works one way.** Nothing done in Telema can change an article.

## What moves when

| In Teme | The keyword in Telema |
|---|---|
| A draft is saved, and its title matches one keyword | Linked, and moved to In Progress |
| Sent for review | Pending, within five minutes |
| Scheduled | Scheduled |
| Published | Published, with the address and date |
| Returned to draft, or unpublished | In Progress |
| Moved to the trash | No change |
| Deleted for good | Unlinked; its status stays |

A keyword moves only when its article changes. Saving a published article again doesn't undo a move someone made in Telema.

## Requirements

- Teme 1.24 or later, with its queue worker and scheduler running
- Telema at an `https://` address your Teme server can reach
- A site in Telema for each Teme site you connect

## Install

1. In your site's admin, open **Plugins › Add plugin**.
2. Find **Telema** in the directory and install it.
3. When it shows as installed, enable it and agree to what it asks for.

To install from Git instead, use the address `https://github.com/Krafty-Sprouts-Media-LLC/telema-for-teme`, the package `krafty-sprouts/telema-for-teme` and the version `^1.0`.

## Connect it to Telema

1. In Telema, open the site's **Settings › Connection** and choose **Direct connection**.
2. Copy the Telema address and the project id. Press **Replace secret** and copy the secret, which is shown only once.
3. In Teme, open the plugin's settings, enter all three, and agree to let the site connect to that address.
4. Press **Check connection**. It names the site it reached in Telema.

If WordPress is still connected to that site in Telema, leave it as it is until your Teme site has replaced the WordPress one.

## Settings

| Setting | What it does |
|---|---|
| Telema address | Where your Telema is, starting with `https://` |
| Project id | The site in Telema to connect to |
| Secret | Signs the plugin in to Telema |
| Content types | Which content gets keywords. Posts, unless you change it |
| Link by title | Links an article by itself when its title matches one keyword. On, unless you turn it off |

The settings page also shows the last 20 updates sent to Telema, and what it answered.

## Link a keyword by hand

Open the article and its **Telema** panel. Type a few of the keyword's words and press **Link**, or leave the box empty to use the article's title.

When several keywords match, the panel lists them. Type the one you want in full and press **Link** again.

## Articles you already published

**Link existing articles**, on the settings page, links every published article whose title matches one keyword.

Teme can't yet tell plugins when an older article was published, so Telema shows the day you linked it as its published date. If those dates matter to you, wait until [Teme supports this](https://github.com/temecms/teme/issues/1221).

## What it can access

| It asks to | Why |
|---|---|
| Read your content, including drafts | To know each article's title, address and status |
| Connect to services outside the site | To reach your Telema, and nothing else |
| Run background jobs | To send updates without slowing the editor |

It sends Telema an article's ID, title, address, status and published date. It never sends the article's text, or anything about your writers and visitors. The secret is stored encrypted.

Teme also lists a host called `telema.invalid`. It's a placeholder Teme requires, and it can never be a real address.

## Problems

| What you see | What to do |
|---|---|
| "Telema refused the project id or secret" | Press **Replace secret** in Telema and save the new one in the plugin's settings. Anything waiting is then sent |
| "The address answered, but it isn't Telema" | Enter only Telema's address, such as `https://telema.example.com` |
| A draft isn't linked | Its title must match exactly one keyword that has no article yet. Link it by hand instead |
| Nothing is sent | Check that your site's queue worker and scheduler are running. **Tools › Jobs** shows what ran |

## Support

Report a problem or ask for a feature in the plugin's [issues](https://github.com/Krafty-Sprouts-Media-LLC/telema-for-teme/issues). Please never include your secret.

## Licence

GPL-2.0-or-later
