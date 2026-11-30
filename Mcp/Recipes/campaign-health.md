---
name: campaign-health
title: Check how a campaign is running
description: Find failed, stuck or silent events of a campaign and who is affected, with the campaign query tools. Read-only.
---
# Campaign health

## When to use
"Is campaign X working?", "why did nobody get the e-mail?", "what is stuck?". Read-only: nothing here writes; the campaign is neither edited nor published.

## You need
- MCP connection with a user that can view campaigns (`campaign:campaigns:viewown` or `viewother`); `lead:leads:view*` for contact names and events.
- The campaign id. If you only have a name: `campaigns_list` `{"search": "<name>"}`.

## Steps
1. `campaign_health` `{"id": <id>}` (period: last 30 days; add `dateFrom` / `dateTo` as YYYY-MM-DD for another, max 366 days). It returns the campaign (events, segments and forms that feed it), the stats and `attention`. `published` false or `publishDown` in the past explains a campaign that does nothing.
2. Read `stats.contacts`: `active` 0 with a published campaign means nobody entered; check `campaign.segments` with `segment_get` / `segment_stats`.
3. Read `attention`: an event with `failed` greater than 0 had failures in the period; an event with `overdue` greater than 0 has contacts scheduled in the past that were not processed (the campaign cron is late or stopped).
4. Events in the tree with `triggered` 0 and `scheduled` 0 whose parent has `triggered` greater than 0: the path is not being taken; check the event `trigger` delay in `campaign.events`.
5. Who is affected: `campaign_contacts` `{"id": <id>, "limit": 20}`; for one of them `contact_campaign_events` `{"contactId": <id>, "campaignId": <id>}` shows `failed`, `scheduled` and `triggerDate` per event (or `contact_journey` for everything the contact is in).
6. Report: state (published, dates), members, one line per event with problems (id, name, failed, overdue), and the likely cause.

## Verify
- Pick one event in `attention` and confirm with `contact_campaign_events` on a contact of that campaign that a row has `failed` true or `scheduled` true with a past `triggerDate`.
- The sum you report for `active` equals `stats.contacts.active`.

## On error
- "Campaign not found" or a permission error: the connection cannot view it (viewown sees only campaigns it created); stop and tell the user.
- `contact_campaign_events` needs `lead:leads:view*` as well; without it report the numbers only.
