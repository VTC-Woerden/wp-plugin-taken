# Weekbericht — plan

Every Monday at 08:00, each team gets one email with all its tasks for that week.
The Taken plugin decides *what* to send; the [VTC Communicatie](https://github.com/VTC-Woerden/wp-plugin-communicatie)
plugin does the sending (template, layout, queue, retries, overview).

---

## 1. Decisions

| question | answer |
|---|---|
| When | Monday 08:00 |
| Which period | Monday 00:00 to Sunday 23:59 of that same week (site time zone) |
| Which tasks | all types: algemeen, bardienst, tellen, fluiten. Tasks without a date are left out |
| Team without tasks | gets nothing |
| How it starts | automatically every week, plus a page in Taken to preview and send a week by hand |
| Who gets it | `team:<id>` → the group linked to that team in Communicatie (for youth teams: the coaches) |

Out of scope for now: a message when a task changes after Monday, reminders the day before,
messages to persons instead of teams.

---

## 2. How it works

```
Monday ~06:00  Taken (WP-Cron)     → for each team with tasks this week:
                                       vtc_comm_queue('weektaken', 'team:14', [...], 'taken')
Monday  08:00  Communicatie worker → fills in the template per person in the linked group, sends
```

The Taken plugin queues the messages on Monday morning *before* 08:00, so the
Communicatie plugin sends them at its normal 08:00 moment. The tasks are read at
queue time (~06:00), so changes made on Sunday evening are included.

### The weekly trigger

A **daily** WP-Cron event `vtc_taken_weekly_check` at about 06:00. It only does something when:

- today is Monday (site time zone), and
- the automatic weekbericht is switched on (setting, see 5), and
- this week was not queued yet (option `vtc_taken_weekbericht_log`, see below).

Why daily and not a WP "weekly" schedule: with a weekly event, a missed run would wait a whole
week, and it needs to be planned on a Monday. A daily check with a "done this week?" flag
is simpler to reason about. WP-Cron intervals are in hours, so after a change between
summer and winter time the check runs at 05:00 or 07:00 instead of 06:00; both are before 08:00.

With the TransIP cron running every 5 minutes, the event runs on time.

### Never twice

`vtc_taken_weekbericht_log` (an option) keeps, per week (`2026-W50`), when it was queued,
by whom (`automatisch` or the user's name) and how many teams. The automatic run skips a week
that is in the log. The manual button shows a warning when the week was already sent,
but still allows it (for example after big changes).

---

## 3. The message

### Template (made by hand in Communicatie > Templates)

Key **`weektaken`**. Example:

- Onderwerp: `Taken {{team}} week {{week}}`
- Tekst:
  ```
  Hoi {{naam}},

  Dit zijn de taken van {{team}} deze week ({{periode}}):

  {{inhoud}}

  Alle taken van jullie team staan ook op {{link}}

  Sportieve groet,
  VTC Woerden
  ```

### Data the Taken plugin passes

| key | example | notes |
|---|---|---|
| `inhoud` | the task list (below) | plain text, Communicatie turns line breaks into paragraphs |
| `week` | `50` | ISO week number |
| `periode` | `7 t/m 13 december` | |
| `aantal` | `3` | number of tasks |
| `link` | `https://vtcwoerden.nl/teams/?team=heren-1` | the team page with the `[vtc_taken]` shortcode |

`{{team}}`, `{{groep}}`, `{{naam}}` and `{{email}}` are filled in by Communicatie itself.

### The task list (`inhoud`)

One block per day, tasks sorted by time, using the existing format functions
(`vtc_taken_format_date`, `vtc_taken_format_time_range`):

```
Zaterdag 12 december
- 09:00 Tellen: VTC Woerden H1 - Taurus H2 (veld 2)
- 10:30 Fluiten: VTC Woerden D3 - Spivo D1 (veld 1, tweede scheidsrechter)
- 14:00 - 17:00 Bardienst

Zondag 13 december
- 11:00 Algemeen: Zaal opruimen na toernooi
```

- **Tellen / fluiten:** type + match title + the description (field, tweede scheidsrechter).
- **Bardienst:** time range (start - end).
- **Algemeen:** title, and the description on the next line when there is one.

Plain text keeps it simple and readable in every mail program. A real HTML table would
need a change in Communicatie (`{{inhoud}}` is always escaped); not needed for now.

---

## 4. Before queueing: checks

The Taken plugin uses the public API of Communicatie (`api.php`):

| check | function | when it fails |
|---|---|---|
| Communicatie active | `defined('VTC_COMM_API_VERSION')` | nothing is queued; warning on the page |
| Template exists | `vtc_comm_template_exists('weektaken')` | warning on the page; automatic run still queues (the template can be made before 08:00) |
| Team reaches someone | `vtc_comm_check_recipient('team:14')` | team is skipped and listed as "niet verstuurd" with the reason, e.g. *Team Dames 1 is niet gekoppeld aan een groep.* |

The result of the last automatic run (sent to N teams, skipped teams with reason) is kept in the
log and shown on the page, so a Takenbeheerder sees it on Monday.

---

## 5. Admin

### Taken > Weekbericht (new page, permission `vtc_manage_tasks`)

- Week picker (default: this week; arrows for previous/next week).
- Per team with tasks that week: team, number of tasks, who gets it
  (`Heren 1 coaches, 3 personen` or the problem in red), a checkbox (ticked when OK),
  and a "Bekijk" link that shows the task list text.
- Button **In wachtrij zetten** → queues the ticked teams. Notice: "Gaat uit op maandag 7 december 08:00"
  (from `vtc_comm_next_send_time()`).
- Above it: status of Communicatie and the template, and the log of this week
  ("Automatisch in de wachtrij gezet op maandag 06:00 voor 9 teams").

### Taken > Instellingen

- New checkbox **Weekbericht automatisch versturen** (default **off**), so nothing goes out
  on production before the template and the groups are ready.

---

## 6. Files (Taken plugin)

| file | what |
|---|---|
| `weekbericht.php` | building the list per team, the text, queueing, the log, the daily cron check |
| `admin-weekbericht.php` | the Weekbericht page and its handlers |
| `admin-settings.php` | the on/off setting |
| `install.php` / `plugin.php` | schedule and unschedule the daily event |
| `README.md` | document the page, the template key and the data keys |

No database change: the log is an option, the tasks table stays as it is.
No change needed in the Communicatie plugin.

---

## 7. Build order

1. ✅ **Text** — `weekbericht.php`: tasks of a team in a week, and the plain-text list. Check with wp-cli on local tasks.
2. ✅ **Page** — Taken > Weekbericht with week picker, preview per team, checks, and the queue button with the log.
3. ✅ **Automatic** — the setting, the daily event and the Monday check.
4. ✅ **Local test** — make template `weektaken`, link groups with test persons, plan tasks in one week,
   queue by hand and automatically (`wp cron event run vtc_taken_weekly_check` with a faked Monday),
   send with *Nu verwerken*, check Mailpit and Overzicht.
5. **Production** — deploy both plugins, make the template, link the teams to groups,
   send one week by hand to check, then switch on *automatisch versturen*.

---

## 8. Open points

- ~~The team page link~~: `/teams/?team=<slug>` checked on the live site (works).
- Teams with sub teams: each sub team is its own `teams` post with its own tasks; it needs its own linked group.
