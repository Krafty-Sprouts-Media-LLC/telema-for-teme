# Telema for Teme: design

Status: approved 18/12/2026. Updated 28/12/2026 for 1.4.0.

## What it's for

Telema holds the keywords a team writes articles for. This plugin links each article on a Teme site to its keyword and keeps the keyword's status right, so nobody updates it by hand.

It works one way: Teme tells Telema. Moving a keyword in Telema never changes an article. It uses Telema's direct connection as it stands, so Telema needs no change.

## Set up

Settings, drawn by Teme:

| Setting | Notes |
|---|---|
| Telema address | `https` only. The administrator agrees to the host when saving it |
| Project id | From the site's Settings, Connection in Telema |
| Secret | Stored encrypted by Teme, never shown again |
| Content types | Which types to link. Posts by default |
| Link by itself | On by default. By address, then by title |

They stand in two sections, Connection and Linking. A banner shows while the connection isn't set up or Telema refuses the secret.

## Its pages

- **Overview**, drawn from Teme's parts, because it changes with the connection: not connected, connected, not answering, refused. Then four figures, **Link existing articles** with its progress, and the ten articles last sent. **Check connection** asks Telema while the person waits, so the answer is there at once.
- **Articles**, a table with search and a filter. Teme allows two actions of a plugin's own in a row's menu, so looking again and choosing a close keyword are one action with choices. It cuts a choice after 24 characters, so choices are numbered and show how each keyword ends; the article's page lists them in full.

A page doesn't refresh itself, so progress is as of when it was opened. A run that has said nothing for ten minutes was cut off, and can be started again.

The pages open for administrators. The permission names no role, so nobody else gets in without being given it. Teme asks for agreement when an update adds a permission, and pauses the plugin until then; a page can't be added without one.

## In the editor

A **Keyword** pane, drawn by the plugin with Teme's own components (`dist/keyword.js`, written by hand, with no build step). It has one state at a time:

- **Not linked:** the closest keywords, by the article's address and then its headline, each with **Link**, and a search.
- **Linked:** the keyword, its status and when it was last sent, with **Unlink**, which asks first.
- Telema not connected, or content of a kind that isn't linked: one line that says so.

Until 1.4.0 this was a panel Teme drew. Such a panel shows every action it declares whatever the article's state, so Link and Unlink stood side by side and nothing said plainly whether the article was linked.

Opening the pane asks Telema nothing; the closest keywords are asked for afterwards. Link sends the keyword's id and title, and the plugin finds it in Telema again before linking, so a page can't name one that isn't free. The status goes out in a job.

The status is Telema's at the last exchange. A change made in Telema since then doesn't show until the next one.

## What is sent

| In Teme | To Telema | The keyword |
|---|---|---|
| A draft is saved, not linked yet | Link by title, when exactly one keyword has that title. Tried again only when the title changes | is linked, then set to match the article |
| A draft is published, still not linked | Link by its address: the one keyword that is the words of its last part, such as `/national-parks-in-wyoming/` | is linked, then set to match the article |
| An article is linked | Its current status | moves to match |
| Sent for review | `REVIEW` | Pending |
| Returned to draft, or unpublished | `DRAFT` | In Progress |
| Scheduled | `SCHEDULED` | Scheduled |
| Published | `PUBLISHED`, with the address and the date it was first published | Published |
| Moved to the trash | Nothing; the link is kept | stays |
| Deleted for good | Unlink | stays |

A status goes out only when it differs from the last one sent, so saving a draft again doesn't pull back a keyword someone moved on in Telema.

## How it works

- **Nothing waits on Telema.** A hook writes the article's new state to the plugin's own table and queues a job. The job sends the newest state, so a burst of changes ends in the right one.
- **Failures.** Telema being down or busy is tried again, then every fifteen minutes until it goes through. A refused secret stops sending and raises the banner.
- **Sent for review.** Teme's own hook says when a review starts and when an article is returned. It also says when a review closes because the article was published or trashed; the plugin leaves those alone, because publishing has its own hook and the trash moves no keyword.
- **Unlinked in Telema.** When Telema answers that an article isn't linked, for example because its keyword went to Trash, the plugin forgets the link.
- **Asks for:** `admin.code` for the editor's pane, `content.read`, `jobs` and `http`. Its manifest also names `telema.invalid`, which can never be a real host, because Teme refuses `http` without a fixed one. The only host it can reach is the one the administrator agrees to.
- **Keeps:** `telema_state`, one row about the connection and the last run, and `telema_links`, with the article's ID, the keyword's ID, title and status, the state to send, the state last sent, and the last error.

## Known limits

- Telema's direct connection has no Ready status, so no article state maps to it.

## Not in the first version

- Changing an article from Telema.
- A keyword column in Teme's lists.
- Creating keywords from Teme.

## Approaches considered

1. **Direct connection, one way (chosen).** Built on both sides already; the plugin holds all the new work.
2. **Two way, as the WordPress plugin is.** Telema would have to call each Teme site, so it needs new routes on both sides and a decision on who may publish by moving a card. Can be added later.
3. **Teme's management API, called by Telema.** No plugin, but also no panel and no linking while writing.

## Building and trying it

- Tests first. Telema is a stand-in that answers as its connection guide says. Unit and database tests never start Teme or touch a site's database.
- Then by hand on a local Teme site, against a test project in Telema: link, review, schedule, publish, unpublish, delete, a wrong secret, and Telema unreachable.
- 1.1.0 was run through all of that but an outage on Teme 4.9.5 and Telema 0.104.0, test copies of both, on 26/12/2026. Teme refuses private addresses, so its requests were handed on to Telema on the same machine without `https`.
