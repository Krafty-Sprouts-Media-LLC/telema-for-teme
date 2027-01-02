# Telema for Teme

Telema for Teme links each article on your site to the keyword it was written for, and keeps that keyword's status up to date in Telema. Write, schedule and publish in Teme as usual: your keyword board follows along by itself.

**You need a Telema workspace.** Telema is a self-hosted workspace where a team plans keywords and follows each one from To Do to Published. Without one, this plugin has nothing to connect to.

## Features

- **Links by itself.** A published article is linked to the keyword its address spells out, so its headline can say more. A draft has no address yet, so it's linked by its title.
- **Takes another plugin's word.** A plugin that knows which keyword an article was written for, such as Yenimibo's, can say so. The headline and the address can then be anything.
- **Follows rewrites and new seasons.** A keyword can have several articles, and Telema shows which is the current one. This needs Telema 0.106.
- **Links by hand.** A Keyword pane in the editor says whether the article is linked, and links or unlinks it in one press.
- **Follows the article.** The keyword moves as the article is drafted, reviewed, scheduled and published.
- **Sends the address and date.** Telema shows where and when each article was published.
- **Sends the author.** On Teme 5, a published article's author becomes its keyword's writer in Telema, when it has none.
- **Waits out problems.** If Telema can't be reached, changes are kept and sent when it's back. Saving and publishing never wait for it.
- **Works one way.** Nothing done in Telema can change an article.

## What moves when

| In Teme | The keyword in Telema |
|---|---|
| A draft is saved, and its title matches one keyword | Linked, and moved to In Progress |
| Sent for review | Pending |
| Scheduled | Scheduled |
| Published | Published, with the address and date |
| Returned to draft, or unpublished | In Progress |
| Moved to the trash | Stays where it is, and says so |
| Deleted for good | Stays where it is, and keeps the article in its list |
| A rewrite or a new season is written and scheduled | Stays Published, and says what's coming |

A keyword moves only when its article changes. Saving a published article again doesn't undo a move someone made in Telema.

## Requirements

- Teme 4.4 or later, with its queue worker and scheduler running
- Telema at an `https://` address your Teme server can reach
- A site in Telema for each Teme site you connect

## Install

1. In your site's admin, open **Plugins › Add plugin**.
2. Find **Telema** in the directory and install it.
3. When it shows as installed, enable it and agree to what it asks for.

Updating to 1.3.0 and to 1.4.0 asks you to agree once more: the plugin gained pages of its own, then a pane of its own in the editor. It does nothing until you do.

To install from Git instead, use the address `https://github.com/Krafty-Sprouts-Media-LLC/telema-for-teme`, the package `krafty-sprouts/telema-for-teme` and the version `^1.0`.

## Connect it to Telema

1. In Telema, open the site’s **Settings** and, under **Connection**, choose **Teme or another site**.
2. Copy the Telema address and the project id. Press **Replace secret** and copy the secret, which is shown only once.
3. In Teme, open the plugin's settings, enter all three, and agree to let the site connect to that address.
4. Open **Overview**. It names the site it reached in Telema. **Check connection** asks again.

If WordPress is still connected to that site in Telema, leave it as it is until your Teme site has replaced the WordPress one.

## Settings

| Setting | What it does |
|---|---|
| Telema address | Where your Telema is, starting with `https://` |
| Project id | The site in Telema to connect to |
| Secret | Signs the plugin in to Telema |
| Content types | Which content gets keywords. Posts, unless you change it |
| Link by itself | Links an article when exactly one keyword matches its address or its title. On, unless you turn it off |

## Overview and Articles

**Overview** says whether Telema answers, counts your articles, and lists the ten last sent.

**Articles** lists every article the plugin has seen. Search it, or show only those with no keyword. From an article's menu:

- **Link keyword: look again** looks for its keyword once more, such as after you added it in Telema.
- **Link keyword: 1. …** links one of the closest keywords, when none is an exact match. **Open** lists them in full.
- **Unlink** takes its keyword away. The keyword keeps its status.

Only administrators can open these pages, until you give someone **Manage keywords in Telema**.

## Link a keyword by hand

Open the article, then **Tools › Keyword**. The pane says **Linked** or **Not linked**.

When it isn't linked, it lists the closest keywords, the one with the article's address first. Press **Link** beside the right one, or type some words to find another. One that already has an article is found too, for a rewrite or a new season.

When it's linked, it shows the keyword, its status in Telema and when it was last sent. **Unlink** takes it away.

## Articles you already published

**Link existing articles**, on Overview, links every published article whose address or title matches one keyword. Telema gets the date each one was first published.

## What it can access

| It asks to | Why |
|---|---|
| Read your content, including drafts | To know each article's title, address and status |
| Connect to services outside the site | To reach your Telema, and nothing else |
| Run its own screens in the admin | To draw the Keyword pane in the editor |
| Run background jobs | To send updates without slowing the editor |

It sends Telema an article's ID, title, address, status and published date, and, once it's published, its author's name and the address of their page, both as readers see them. It never sends the article's text, an email address, or anything about your visitors. The secret is stored encrypted.

Teme also lists a host called `telema.invalid`. It's a placeholder Teme requires, and it can never be a real address.

## Problems

| What you see | What to do |
|---|---|
| "Telema refused the project id or secret" | Press **Replace secret** in Telema and save the new one in the plugin's settings. Anything waiting is then sent |
| "The address answered, but it isn't Telema" | Enter only Telema's address, such as `https://telema.example.com` |
| An article isn't linked | The last part of its address, or its title, must be the same as exactly one keyword that has no article yet. Choose a close one in its menu on **Articles**, or link it by hand in the editor |
| Nothing is sent | Check that your site's queue worker and scheduler are running. **Tools › Jobs** shows what ran |

## Support

Report a problem or ask for a feature in the plugin's [issues](https://github.com/Krafty-Sprouts-Media-LLC/telema-for-teme/issues). Please never include your secret.

## Licence

GPL-2.0-or-later
