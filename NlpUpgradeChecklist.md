# Moving a site from V7_3 to V7_4

This is the checklist for moving a site that runs NLP Services 7.3 (installed by composer from the `NLP_Services_V7_3` branch) to 7.4.  Every site moves to V7_4 by the end of January 2027.  After that, versions before 7.4 get no more changes, so any fix reaches a site only once it runs V7_4.  Each site keeps its database, users and content.  For a brand-new site, follow NlpReadMe.md instead.

| Site | Moved to V7_4 |
|---|---|
| oregonnlp.org | 2026-12-30 |
| mtdemsnlp.org | |
| mississippinlp.org | |
| specialnlp.org | |
| sandboxnlp.org (test) | |
| nlpdebug.org (test) | |

The earlier checklist, for upgrading from Drupal 10 and V7_2_1 to Drupal 11 and V7_3, is in this file at the `7.3.1` tag.

Throughout, `myAccount` is the cPanel account, `myStateName` is the directory holding `composer.json`, `vendor` and `web`, and `drush` is the alias from "Add a drush alias for the SSH shell" in NlpReadMe.md (or `vendor/bin/drush` where there is no alias).  Run every command over SSH from `/home/myAccount/myStateName` unless it says otherwise.

## What V7_4 changes

V7_4 was started to support states whose party committees aren't counties: in North Dakota a committee is a legislative district made of parts of counties.  For a state organized by county, like Oregon, Montana and Mississippi, the pages work as before, except that the VoteBuilder committee is now called a committee instead of a county.  V7_4 also:

- Stores the house district as text, for North Dakota's subdistricts (4A, 4B, 9A, 9B).
- Works with Guzzle 8, which Drupal 11.5 sites get.
- Adds Step 10 of the NLP configuration, which installs the default NL instructions for committees that don't have their own.
- Adds an `@committee` token to the turf delivery email.  `@county` still works.
- Reads the early voting date that V7_2_1 saved under its old name, so the Election Configuration page no longer warns about it.

The database updates rename columns, so **once they have run, V7_3 can't use the database**.  Going back means restoring the backup from step 1.

## 1. Before you start

- [ ] Pick a quiet time.  Turn off the cron job in cPanel for the duration (comment it out), so nothing runs halfway through.
- [ ] Back up the database: `drush sql:dump --extra-dump=--no-tablespaces --gzip --result-file=$HOME/backup-$(date +%F).sql` (it writes `backup-<date>.sql.gz`).  Check it's complete: `zcat ~/backup-$(date +%F).sql.gz | tail -n 1` says `-- Dump completed`.  (Without `--no-tablespaces`, MySQL 8 stops with "Access denied; you need (at least one of) the PROCESS privilege(s)", because cPanel database users don't have that privilege.)
- [ ] Check which branch the site follows: `grep nlpservices composer.json` shows `dev-NLP_Services_V7_3`.
- [ ] Check there are no pending updates from before: `drush updatedb:status` says "No database updates required".  If it lists any, run `drush updb -y` and `drush cr` while still on V7_3, and check the site works, before going on.

## 2. Switch to V7_4

- [ ] `composer require 'drupal/nlpservices:dev-NLP_Services_V7_4'`
- [ ] Check it landed: `grep version web/modules/custom/nlpservices/nlpservices.info.yml` says `7.4`.
- [ ] `drush updatedb:status` lists updates 10010 to 10014 (and 10009 if the site never ran it).
- [ ] `drush updb -y`.  Write down the messages.  For a site organized by county, they should be:

  | Update | What it does | Message |
  |---|---|---|
  | 10009 | Adds the user field `field_committee` (only on a site that never ran it) | Created the field_committee storage. Added field_committee to user accounts. ... |
  | 10010 | Creates the `nlp_ac_history` table if it's missing | Created table nlp_ac_history.  (Or: Table nlp_ac_history already exists.) |
  | 10011 | Renames the `county` column to `committee` where it holds the VoteBuilder committee, and the coordinator scope `county` to `committee` | Renamed county to committee in nlp_awards, nlp_coordinator, ... Changed N coordinator scopes from county to committee. Moved the committee names to nlpservices-committee-names. |
  | 10012 | Adds the geographic county to turfs, NLs and coordinators | Added nlp_turf.turfCounty. Added nlp_nls.county. Added nlp_coordinator.county. Set the county of N turfs from their voters. |
  | 10013 | Renames the party organization `hd` to `ld` | Nothing to change. |
  | 10014 | Stores the house district as text | The HD is now text in nlp_coordinator.hd, nlp_legislative_fixes.hd, ... |

  The table lists only the tables the site has, so a site without turfs or coordinators shows fewer names.
- [ ] `drush cr`

## 3. Check the settings

- [ ] Reports → Status report: no NLP Services errors.
- [ ] Configuration → People → Account settings → Manage fields: if the user accounts still have a County field (`field_county`), the committees haven't been moved to Committee yet.  Open `/nlp-awake-form` and run "Copy County to Committee".  Open a few NL and coordinator accounts (People → Edit) and check Committee shows the same name County does.  Then delete the County field.
- [ ] NLP configuration → Party organization (`/nlpservices-party-organization`): "by county" for every state except North Dakota.  It defaults to that, so normally nothing needs changing.
- [ ] NLP configuration → Step 4, Election configuration: the early voting date shows.  Click "Save configuration" once, which stores the date under its new name.
- [ ] NLP configuration → Step 10, install the default NL instructions.  It skips committees that already have their own, so it's safe to run.
- [ ] Manage committee → "Edit the body of the email to deliver a turf to an NL" (`/nlpservices-turf-delivery-message`): a message saved before 7.4 still works, since `@county` is still filled in with the NL's committee.  Change it to `@committee` when you next edit it.
- [ ] Turn the cron job in cPanel back on.  After 15 minutes, the Enable Cron tasks page shows the last run, and the cron tasks the site used are still selected.

## 4. Test

For an idle site (specialnlp, or one without an election coming up), the first two and the last are enough.

- [ ] An NLP admin, a coordinator and an NL can each log in and see their own pages.  The coordinator and the NL see their own committee's turfs.
- [ ] A coordinator's turf list, and assigning a turf to an NL.
- [ ] A walk sheet PDF: instructions, map page, voter pages.
- [ ] NL data entry: record a contact; the historical contacts show the NL's name.
- [ ] An email to an NL arrives, as HTML (SMTP).
- [ ] Reports → Recent log messages: no new PHP errors.

## 5. If it goes wrong

- [ ] Go back to the V7_3 code: `composer require 'drupal/nlpservices:dev-NLP_Services_V7_3'`.
- [ ] Restore the database: `gunzip < ~/backup-<date>.sql.gz | drush sql:cli`.
- [ ] `drush cr`, and turn the cron job back on.

Keep the backup until the site has run cleanly on V7_4 for a couple of weeks.
