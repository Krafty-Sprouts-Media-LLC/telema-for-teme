# Telema for Teme: design

Status: approved 18/12/2026.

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
| Link by title | On by default |

Two buttons:
- **Check connection** says which Telema project it reached, or what is wrong.
- **Link existing articles** goes through the published articles and links each whose title matches a keyword.

Under them, the last 20 things sent and what Telema answered. A banner shows while the connection isn't set up or Telema refuses the secret.

## In the editor

A **Telema** panel:

    Linked · Published
      Keyword      elk season in utah
      Status       Published
      Last sent    18/12/2026, 14:20
    [ Unlink ]

    Not linked
    [ Link ]   type some of the keyword's words; empty uses the article's title

One exact title, or a single match for words someone typed, is linked. Otherwise the panel lists what it found, and the person types one in full. A list to choose from isn't possible yet: Teme asks a panel for its choices without saying which article is open.

The status is Telema's at the last exchange. A change made in Telema since then doesn't show until the next one.

## What is sent

| In Teme | To Telema | The keyword |
|---|---|---|
| A draft is saved, not linked yet | Link by title, when exactly one keyword has that title. Tried again only when the title changes | is linked, then set to match the article |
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
- **Sent for review.** Teme sends plugins no hook for it yet ([temecms/teme#1220](https://github.com/temecms/teme/issues/1220)). Every five minutes the plugin lists the articles in review, and those it last saw in review that have left it. The keyword can be up to five minutes behind.
- **Unlinked in Telema.** When Telema answers that an article isn't linked, for example because its keyword went to Trash, the plugin forgets the link.
- **Asks for:** `content.read`, `jobs` and `http`. Its manifest also names `telema.invalid`, which can never be a real host, because Teme refuses `http` without a fixed one. The only host it can reach is the one the administrator agrees to.
- **Keeps:** one table, `telema_links`, with the article's ID, the keyword's ID, title and status, the state to send, the state last sent, and the last error.

## Known limits

- Teme doesn't tell plugins when an older article was first published ([temecms/teme#1221](https://github.com/temecms/teme/issues/1221)). Linking existing articles sends the address without a date, and Telema then uses the day it was linked.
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
