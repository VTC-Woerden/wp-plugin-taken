# Wijzigingsmail and daily Nevobo update — plan

When a task changes after the planning of a half year is finished, the team gets one email
the next morning with all of its changes. While a half year is still being planned, nothing is sent.

The Nevobo matches are also updated automatically every day at 05:45, and a new page shows
everything each update changed (section 6).
Like the [weekbericht](PLAN-weekbericht.md), Taken decides *what* to send and the
[VTC Communicatie](https://github.com/VTC-Woerden/wp-plugin-communicatie) plugin does the sending.

---

## 1. Decisions

| question | answer |
|---|---|
| When are changes reported | only for tasks in a season (half year) that is marked **klaar** |
| Seasons | the existing ones: `2026-1` = Voorjaar (January to June), `2026-2` = Najaar (July to December) |
| Which changes | a task added, changed (date, time, title, description, team) or removed |
| From where | every change: by hand in Taken, assigning tellen/fluiten to a match, and the Nevobo import (a match moved or cancelled) |
| Which tasks | only tasks from today on; changes to past tasks are never reported |
| When sent | one email per team, at the next 08:00 (the normal Communicatie send time) |
| Many changes | all changes of a team since the last email are in one email |
| Who gets it | `team:<id>`, the group linked to that team, same as the weekbericht |
| Template | `takenwijziging`, made by hand in Communicatie > Templates |
| Nevobo update | automatic every day at 05:45, before the change emails are queued, plus the existing button by hand; every run is logged |
| Nevobo overview | new page Taken > Nevobo-updates with every run and what it changed |

Out of scope: sending sooner than the next 08:00 (would need "send now" in Communicatie),
telling who made the change, messages to persons instead of teams.

Why per season and not one switch: the next half year is planned while the current one is
still running. With one switch, changes in the running half year would go unreported while
the new one is being made. Per season, Najaar 2026 can be **klaar** while Voorjaar 2027 is still being filled in.

---

## 2. How it works

```
Any time       Taken: a task is added, changed or removed
               → when the task (old or new date) is in a season that is klaar and not in the past:
                 save one row in wp_vtc_taken_changes

Daily  05:45   Taken: Nevobo update (section 6); a moved or cancelled match changes its tasks,
               and those changes are recorded like any other change

Daily ~06:00   Taken (the existing daily event vtc_taken_weekly_check)
               → per team: combine its open changes into one text
                 vtc_comm_queue('takenwijziging', 'team:14', [...], 'taken')
                 mark those changes as queued
Daily  08:00   Communicatie worker sends them
```

A change made after 06:00 is in the email of the next day.

### Recording a change

The three functions that write tasks are the only place where changes are recorded:
`vtc_taken_add_task()`, `vtc_taken_update_task()` and `vtc_taken_delete_task()` (`database.php`).
They are already used by the admin screens, the match tasks and the Nevobo import.
One exception: `vtc_taken_delete_match_tasks()` deletes with one query. It is changed to
delete the tasks one by one through `vtc_taken_delete_task()`, so a cancelled match is recorded too.

What is saved, per change:

| situation | rows |
|---|---|
| new task | `nieuw` for the team |
| task removed | `verwijderd` for the team |
| date, time, title or description changed | `gewijzigd` for the team, with the old and new text |
| task moved to another team | `verwijderd` for the old team, `nieuw` for the new team |
| task moved into a klaar season (from one that is not klaar) | `nieuw` |
| task moved out of a klaar season (to the past or a season that is not klaar) | `verwijderd` |
| saved without a real change | nothing |

A row is only saved when the old or the new date is in a season marked klaar, and that date is
today or later. Tasks without a date are ignored, just like in the weekbericht.

### Combining the changes of one team

Before queueing, all open rows of one task are combined into one line, so the email shows
the difference between the last email and now:

- added and later removed again → nothing
- added and later changed → `nieuw`, with the newest text
- changed several times → `gewijzigd`, from the first old text to the newest text
- changed and changed back → nothing
- changed and later removed → `verwijderd`, with the old text from before the first change

When nothing is left for a team, it gets no email.

### Monday and the weekbericht

On Monday the weekbericht shows the new state of this week anyway. So when the weekbericht of
this week was queued that same morning, new and changed tasks in this week are left out of the
change email of that team (and marked as handled, skipped `weekbericht`), so the team does not get
the same news twice. A task in this week that was **removed** stays in the change email: the
weekbericht cannot show what is gone.

The 06:00 event (`vtc_taken_weekly_check`) was a WP `daily` event. It is now a single event at a
fixed 06:00 site time like the Nevobo update, because a `daily` event would run at 05:00 in summer,
before the 05:45 Nevobo update. The old repeating event is replaced automatically.

---

## 3. The message

### Template (made by hand in Communicatie > Templates)

Key **`takenwijziging`**. Example:

- Onderwerp: `Wijziging in de taken van {{team}}`
- Tekst:
  ```
  Hoi {{naam}},

  Er is iets veranderd in de taken van {{team}}:

  {{inhoud}}

  Alle taken van jullie team staan op {{link}}

  Sportieve groet,
  VTC Woerden
  ```

### Data the Taken plugin passes

| key | example | notes |
|---|---|---|
| `inhoud` | the list of changes (below) | plain text |
| `aantal` | `3` | number of changes |
| `link` | `https://vtcwoerden.nl/teams/?team=heren-1` | the team page, same as the weekbericht |

### The list of changes (`inhoud`)

Sorted by date of the task, in three groups (a group without lines is left out).
The task lines use the same format as the weekbericht, with the day in front:

```
Nieuw
- Zaterdag 12 december 09:00 Tellen: VTC Woerden H1 - Taurus H2 (veld 2)

Gewijzigd
- Zaterdag 19 december 14:00 - 17:00 Bardienst
  was: Zaterdag 12 december 14:00 - 17:00 Bardienst

Vervallen
- Zondag 13 december 11:00 Zaal opruimen na toernooi
```

---

## 4. Database

New table **`wp_vtc_taken_changes`** (DB version bump in `plugin.php` / `install.php`):

| column | what |
|---|---|
| `id` | |
| `task_id` | the task (stays after the task is deleted) |
| `team_id` | the team that gets the email |
| `change_type` | `nieuw`, `gewijzigd` or `verwijderd` |
| `old_line` | the task as text before the change, for example `Zaterdag 12 december 14:00 - 17:00 Bardienst` (empty for `nieuw`) |
| `new_line` | the task as text after the change (empty for `verwijderd`) |
| `task_date` | date of the task (the new one, or the old one when removed), for sorting and the Monday rule |
| `created_at` | when it changed |
| `queued_at` | when it was handled: put in the Communicatie queue, or skipped; `NULL` = still open |
| `skipped` | `''` when it was sent, or why not: `handmatig` (*Niet versturen*), `weekbericht`, `niets` (changes cancelled out), `geen-ontvangers` |

Rows older than a year are removed by the daily event.

The seasons marked klaar are an option: `vtc_taken_seasons_klaar` = `array('2026-2')`.

---

## 5. Admin

### Taken > Instellingen

New section **Wijzigingsmails**:

- Per season (the current one and the next one, plus any later season that has tasks): a checkbox
  **Klaar: wijzigingen melden**, with the label from `vtc_taken_season_label()` (`Najaar 2026`).
- Text: "Vink een halfjaar pas aan als de eerste versie van de planning af is.
  Vanaf dat moment krijgt een team de volgende ochtend een e-mail als er iets aan zijn taken verandert."
- Ticking a season only affects changes made after that moment; earlier changes are not sent.

### Taken > Wijzigingen (new page, permission `vtc_manage_tasks`)

- The open changes per team (not yet queued): team, who gets it (same check as the weekbericht),
  the change lines, **Bekijken** (the real email, via `vtc_comm_preview()`) and **Test naar mij**
  (via `vtc_comm_send_test()`), the same as on the Weekbericht page.
- Per team a button **Niet versturen**: marks its open changes as handled, for example after
  a mistake that was fixed right away.
- Below: **Afgehandeld in de laatste 30 dagen**: per email or skip, when, which team, how many changes (opens to the text), and why it was not sent when it was skipped.
- Warnings at the top when Communicatie is not active, the template `takenwijziging` does not exist,
  or no season is marked klaar.

---

## 6. Daily Nevobo update

Now the matches are only imported when someone clicks the import button on Taken > Wedstrijden.
That stays, and a daily automatic run is added.

### The cron

- A WP-Cron event **`vtc_taken_nevobo_import`** every day at **05:45** (site time zone), planned
  on `init` when it is not planned yet and removed when the plugin is deactivated (`nevobo-cron.php`).
- It runs the existing `vtc_taken_import_matches()` (home matches from the hall export, then
  the away matches from the club export).
- Setting on Taken > Instellingen: **Nevobo elke dag automatisch bijwerken** (default **on**:
  the import itself sends no emails).
- A lock (an option, added with `add_option()` so only one update can get it; one older than 10 minutes is removed) so the automatic run and the button never run at the same time.
  The second one does not wait: it stops and is logged as `overgeslagen`.
- With the TransIP cron every 5 minutes (see Communicatie README) it runs on time.

**Why 05:45:** the change emails are queued at 06:00 and sent at 08:00. When the update runs
just before that, a match that Nevobo moved during the night reaches the team the same morning.

**Summer and winter time:** a WP-Cron `daily` event repeats every 24 hours, so after the clock changes
it would run at 04:45 or 06:45, and 06:45 is after the 06:00 queue. So this event is a single event
(`wp_schedule_single_event`) that plans the next one for the next 05:45 site time each time it runs.
It then stays at 05:45 all year. When a run is missed, `init` plans it again.

### What is logged

`vtc_taken_import_matches()` already decides per match what changed. Instead of only building texts,
it also saves every run and every change in two new tables (`nevobo-log.php`). The notice after the
button stays as it is.

**`wp_vtc_taken_imports`**, one row per run:

| column | what |
|---|---|
| `id` | |
| `started_at` | when it ran |
| `run_by` | `automatisch` or the name of the user who clicked the button (`by` is a reserved word in MySQL) |
| `status` | `ok`, `fout` (Nevobo could not be read) or `overgeslagen` (an update was already running) |
| `error` | the error text; with status `ok` a warning, for example when the away matches could not be read |
| `count_new`, `count_changed`, `count_cancelled` | home matches |
| `count_away` | away matches added or changed |

**`wp_vtc_taken_import_changes`**, one row per home match that changed:

| column | what |
|---|---|
| `import_id` | the run |
| `match_id`, `code` | the match |
| `change_type` | `nieuw`, `gewijzigd`, `vervallen` or `verplaatst` (to another hall) |
| `old_text` | the match before, for example `za 12 dec 10:30, veld 2, VTC Woerden H1 - Taurus H2` (empty for `nieuw`) |
| `new_text` | the match after |
| `tasks_text` | what this did to the tasks, for example `Tellen Heren 2 verplaatst` or `Fluiten Dames 1 verwijderd` (empty when the match had no tasks) |

Runs older than a year are removed by the daily event. Runs without any change are kept too,
so the page shows the update really ran.

### Taken > Nevobo-updates (new page, permission `vtc_manage_tasks`)

- At the top: when the last update ran and whether it went fine; when the next automatic one is planned;
  a button **Nu bijwerken** (the same import as on Taken > Wedstrijden).
- A red notice when the last automatic update failed, with the error. The menu item gets a red
  bubble with the number of failed runs since the last successful one.
- A list of runs, newest first, 30 per page: date and time, by whom, status, and the counts
  (`2 gewijzigd, 1 vervallen`). A checkbox **Alleen updates met wijzigingen** hides the empty runs (on by default).
- Each run opens to show its match changes: type, before → after, and what happened to the tasks.
  The first import of a season (many new matches) shows the first 20, the rest opens with "Toon alle 134".
- A run that failed, was skipped or has a warning is always shown, also with the checkbox on.
- The red markers on Taken > Wedstrijden and the button **Wijzigingen gezien** stay as they are.

---

## 7. Files (Taken plugin)

| file | what |
|---|---|
| `wijzigingen.php` (new) | recording changes, the seasons option, combining, the text, queueing |
| `admin-wijzigingen.php` (new) | the Wijzigingen page and its handlers |
| `database.php` | add/update/delete call the recording |
| `matches.php` | `vtc_taken_delete_match_tasks()` deletes one by one |
| `weekbericht.php` | the daily event also runs the change emails; Monday rule |
| `admin-settings.php` | the Wijzigingsmails section and the Nevobo on/off setting |
| `nevobo-log.php` (new) | the log tables, the texts, saving and reading runs and changes |
| `nevobo-cron.php` (new) | the daily Nevobo event, the lock, cleaning up old runs |
| `admin-nevobo.php` (new) | the Nevobo-updates page, the *Nu bijwerken* button and the menu bubble |
| `matches.php` | `vtc_taken_import_matches()` saves its changes in the log tables |
| `admin-matches.php` | the import button also logs the run (`by` = the user) |
| `install.php` / `plugin.php` | the three new tables, DB version, plan and remove the Nevobo event |
| `README.md` | the page, the template key and the data keys |

No change needed in the Communicatie plugin (uses API version 2 for preview and test).

---

## 8. Build order

1. ✅ **Recording** — the table, the seasons option, recording in add/update/delete and the match delete.
   Check with wp-cli: change tasks in a klaar and a not-klaar season, look at the rows.
2. ✅ **Text** — combining the rows per team and the plain-text list. Check the combine rules with wp-cli.
3. ✅ **Page** — Taken > Wijzigingen with preview, test, *Niet versturen*, and the setting on Instellingen.
4. ✅ **Automatic** — the daily event queues the change emails; the Monday rule with the weekbericht.
5. **Local test** — template `takenwijziging`, mark a season klaar, change tasks by hand, by assigning
   a match and with a faked Nevobo change, run the daily event, send with *Nu verwerken*, check Mailpit.
6. ✅ **Nevobo log** — the two log tables; `vtc_taken_import_matches()` saves runs and changes; the button logs too.
   Check by changing a local match's time in the database and importing again.
7. ✅ **Nevobo cron** — the daily 05:45 event, the lock and the setting.
   Check with `wp cron event run vtc_taken_nevobo_import`.
8. ✅ **Nevobo-updates page** — the list of runs, the details, *Nu bijwerken*, the failed notice and bubble.

Steps 6 to 8 do not depend on steps 1 to 5 and can be built first.
