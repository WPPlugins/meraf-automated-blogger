# Changelog — MERAF Automated Blogger

Every version of MERAF Automated Blogger, newest first. A version's changes are written here, and in `readme.txt`'s changelog, when the version is set.

## 2.0.4

- Fixed: accepting, adding, replacing or discarding a proposal (the voice guide, reader groups, words and facts, keywords) could act on a newer one that arrived while you were reading. It now acts on the proposal the page showed, and if a newer one came, nothing changes and you're asked to read it first.
- Fixed: a flood of app registrations could fill the plugin's 1,000 places and turn every new app away for a month. When full, registrations that never connected make room, and the Activity tab records at most 20 registrations an hour.
- Changed: the connection screen names an app whose publisher it doesn't know as "an app that calls itself …", with where it sends you back, and its lists say exactly what a connection may read and change.
- Changed: while Claude works through its connection, what it saves goes through WordPress's own HTML filter, as the website's own writer always has.
- Fixed: the article checks and the keyword register could name another person's unpublished post to Claude; it's now "an unpublished post on this website".
- Fixed: learning the website's voice could read the front page even when it was unpublished or had a password.
- Fixed: a malformed app registration wrote PHP warnings to the debug log.
- Changed: connection requests waiting for an answer are limited for everyone together as well as per network, so a flood can't fill the database.
- Changed: a refresh token used twice at once still works, as Claude needs, but no more than that.
- Fixed: deleting the plugin with "Remove data" on a multisite network cleaned only one site; each site's own choice now applies, and the choices you made on its screens go too.
- Fixed: a settings field sent as a list wrote a PHP warning to the debug log.
- Changed: when no return address was asked for, the connection screen says you'll go back to the address the app's description names, rather than guessing one.

## 2.0.3

- Fixed: opening a connection's approval screen read the app's published description at once, so a link opened by a signed-in administrator could make your website fetch and store one an attacker named. The screen now reads only what your website already has, names an app it hasn't read yet by its publisher's address, and says that choosing Allow reads it. Don't allow reads nothing.
- Fixed: a connection's token could sign in outside the MCP server, on admin-ajax.php, admin-post.php and the comment form, when the address named the MCP server's route, and act there with the rights of the administrator who approved it. It now signs in on the MCP server alone.
- Fixed: a shortcode written in an article's text, such as [gallery], ran when the article was shown, so a web page Claude read while researching could put a form or a list on your article. Square brackets in articles are now always shown as text.

## 2.0.2

- Fixed: a proposed fact whose source named two pages, or had a note beside its page, was saved as one broken address with its spaces taken out, and an address with encoded characters (a page whose address has accents, for instance) lost them when your facts were saved. Each page a fact names is now kept as an address of its own, and anything else in its source is left out.
- Fixed: a connection's access token could reach the website's other REST routes, through the MCP server's address naming another route, with the rights of the administrator who approved it. It now signs in on the plugin's MCP server only, and any other route refuses it.
- Changed: while Claude works through its connection, it can't install, change or remove plugins, themes or users, update WordPress or its files, or import and export, whatever the administrator who approved it may do.
- Changed: an app's published identity document is fetched only once an administrator opens the approval screen for its connection. The public sign-in address only passes the request on, and with "Only Claude may connect" on, no other app's host is ever asked.

## 2.0.1

- Changed: the plugin's author is QRSVP Team (qrsvp.pro), and it's published under QRSVP's WordPress.org account.

## 2.0.0

- Changed: pictures made by AI (with "Make a new picture" and Try again), research again on a schedule (with Run now) and skills are now MERAF Automated Blogger Pro's, a separate plugin from merafsolutions.com. Everything else stays free, with no limit on plans or articles; what those parts made and stored stays, and is used again with Pro.
- Changed: an article's image is none, from the Media Library (a title card when none fits) or a title card. A website or plan set to pictures made by AI keeps that choice, shown as not available now, and its articles get title cards.
- Added: where MERAF Automated Blogger Pro is mentioned: Get Pro in the plugin's row on the Plugins screen, one row on the SEO and images tab, one card on the Settings tab and one bar you can close for good; only for people who can install plugins, never with Pro installed, with no tracking, and all hidden by the meraf_blogger_show_upgrade_prompts filter.
- Changed: the hooks other plugins build on are at version 2 (MERAF_BLOGGER_API_VERSION), with MERAF_Blogger_Admin::hook() for their own scripts and styles.
- Changed: the WordPress.org listing shows eight screenshots, all of the free plugin.

## 1.9.0

- Changed: pictures made by AI, research again on a schedule and skills each reach the rest of the plugin through its hooks, ready for MERAF Automated Blogger Pro; what they do is unchanged.
- Added: hooks for other plugins to build on, with MERAF_BLOGGER_API_VERSION and meraf_blogger_loaded: settings and their sections, image modes, an article's fields and checks, its featured image, the brief, proposals, the watch, MCP tools, tabs, the Dashboard, the SEO and images and Settings tabs, Help and Activity.
- Fixed: saving a tab kept only the settings known at that moment; a setting the plugin doesn't know now (another plugin's, while it's deactivated) is kept as stored, and an image option nothing offers now stays chosen, showing as "not available now" and giving articles a title card.
- Changed: an entry on the Activity tab that no part names reads in plain words instead of its code.

## 1.8.2

- Fixed: the check for symbols many fonts lack used mb_ord(), which WordPress itself provides only from 7.1 while the plugin works from 6.9 (Plugin Check's error); it reads each character's code itself now.

## 1.8.1

- Added: the plugin's icon in Easy Updates Manager's plugin list, where it showed a grey plug, until WordPress.org lists the plugin and gives its own.

## 1.8.0

- Added: View details on the Plugins screen, as WordPress.org shows it: the description, installation, FAQ, ten screenshots and the changelog, under the plugin's banner. It reads the plugin's own readme and pictures, sends nothing anywhere, and gives way to WordPress.org's own page once the plugin is listed there.

## 1.7.4

- Added: “Make a new picture” in the post editor, under an article's featured image: a new picture made by AI from the article's picture description (change it first if you like), in your picture style, as when the article was sent. It says what it's made with and what it costs before you press it, asks first, keeps the picture before in your Media Library, and shows the new one when it's ready. A live article's cached pages are cleared when its picture changes.

## 1.7.3

- Added: an open slot your AI provider can't write yet says when it can: "Claude can write it from November 21, 2026 9:00 am (3 days ahead)". A run writes only the slots within each plan's "Write ahead" days, so a slot further out waits, while another plan's slots may be written first. It shows on the calendar, in each plan's slots, and on a closed plan's next slot.
- Fixed: with OpenAI, Gemini or Anthropic's API chosen, the calendar, the Plans tab and each plan's settings named Claude ("Open: Claude writes it…", "Plan it for Claude"); they name your AI provider now, and the Plans tab says how your website keeps up by itself (every 15 minutes, at most "Most articles per run" in any four hours), with a warning when your plans need more, or more a month than your limit, instead of advice for Claude's scheduled task.
- Added: the Activity tab shows 20 entries a page, with how many there are and links to each page; Screen Options, at the top right of that tab, sets your own number.
- Added: Help, at the top right of every tab: how the plugin works, what the tab you're on is for and what its options mean, getting started, the words it uses, troubleshooting, and what it costs, worded for your AI provider, with links to your setup steps, the Activity tab, Settings and your provider's own help.

## 1.7.2

- Changed: articles use ordinary characters only. The writing rules ask for letters, numbers and punctuation (in any language) and currency signs, a list for a checklist and Yes or No in a table; a symbol many fonts don't have, such as ☐ ✓ ★ or an emoji, is a problem your website names, with where it is, so it's fixed before the article is scheduled instead of showing as an empty box.

## 1.7.1

- Fixed: on a phone, the tables on the Keywords and Activity tabs scroll sideways in their own box, each column with room to read, instead of squeezing their words a few letters to a line.

## 1.7.0

- Added: Run now, beside Save under Settings → Research again on a schedule: tick the parts to research again (keyword ideas, words and facts, reader groups, voice guide) and select Run, whether the schedule is on or not. What it brings back is only what's new, and waits for your approval or is saved within your rules, as you chose. With an API key your website starts it at once in the background; with Claude in your Claude account, Run opens a new Claude chat with the request typed, and one chat does every part you ticked, or you leave it to your scheduled task's next run. The card says what's being researched or waiting for Claude, with Open Claude.

## 1.6.1

- Changed: on the Plans tab each plan is a card that opens and closes: closed, it shows the plan's name, whether it's on, its schedule, its articles a week and its next slot; select it and it slides open on its calendar and buttons. The only plan, and the plan you just saved or switched, open by themselves, so several plans no longer make a long page.

## 1.6.0

- Added: research again on a schedule (Settings). The research behind your keyword ideas, words and facts, reader groups and voice guide is done again, the parts you tick, every week to every six months, one part a day at most, keyword ideas first. With an API key your website asks your AI provider; with Claude in your Claude account, the next run of your scheduled task does it after its articles, so your task needs no change. Before you turn it on, a modal says what it costs.
- Added: what scheduled research brings back waits for your approval, or is saved automatically, within your rules. Keywords and lines are only added, never one you deleted, and keywords already in your list keep your priority. A voice guide or reader groups you wrote, changed or restored wait for you instead, and so do new readers that leave out a group one of your plans writes for. The Writing tab offers Restore the previous version. An email each time (Settings → Emails).
- Changed: reader groups proposed again keep their place in your plans, even under a new name.
- Changed: under each Generate button, when that part is next researched on a schedule.
- Changed: keyword proposals, asked for or scheduled, leave out keywords already in your list or that you deleted from it, however they're written ("QR RSVP" and "qr-rsvp" are one).
- Added: scheduled research is given what your website has saved and brings only what is new and unique: no keyword or close variant you have, no line that says what yours already say. Research that finds nothing new leaves nothing waiting and sends no email. Its words and facts can only be added to yours, never replace them.
- Changed: words and facts are compared ignoring case, punctuation and the source page, so the same line isn't added twice.

## 1.5.1

- Fixed: with OpenAI, Gemini or Anthropic's API, your website's writer often went without Search Console's numbers: Site Kit by Google gives them only to someone signed in, and the writer works in the background. It now uses the numbers last read while you or Claude were signed in (when Claude connects, when you press Write now or open the plugin's screens), for up to 14 days, and the Keywords tab says when they were last read.

## 1.5.0

- Added: choose your AI provider in Settings: Claude in your Claude account (as before), OpenAI, Google Gemini, or Claude with an Anthropic API key. With an API key your website writes by itself, from WordPress's scheduler, through WordPress's own AI Client and the key in Settings → Connectors (WordPress 7.0 and later), with the same brief, checks, review modes and emails as Claude's runs.
- Added: the tab after Skills follows your AI provider ("Connect OpenAI", "Connect Gemini", "Connect Anthropic"): its checks, each with the button that fixes it, the setup in steps (the provider's plugin, an API key, Settings → Connectors, the model and a monthly limit), Test the connection, what it's writing now with Stop, Write the next article now, and what it costs and what is sent.
- Changed: "Generate with Claude" is named after your AI provider; with OpenAI, Gemini or Anthropic's API, your website asks it in the background and the proposal appears on the page as Claude's does.
- Added: before an article your AI provider wrote is filed, your website opens each source it cites; one that doesn't exist goes back to be fixed.
- Added: a monthly limit of articles written through your website (30 unless you change it), with one email when it's reached, and an email when an article couldn't be written after three tries.
- Changed: while another AI provider writes, a Claude run that still connects is told so and writes nothing, so nobody pays twice.
- Fixed: the Activity tab showed words and facts proposed, keywords proposed and a proposal asked for by their codes.
- Fixed: deleting the plugin with "Remove data" ticked left the keyword proposal and the requests waiting for a proposal behind.
- Fixed: a picture that couldn't be saved on the server left its temporary file behind.
- Fixed: through Claude's connection, Site Kit by Google refused Search Console's numbers on some websites, saying permissions were missing, though they had been granted.

## 1.4.0

- Added: a picture that couldn't be made can be asked for again. The Dashboard lists each article whose picture failed, with your provider's last answer, a Try again button that asks for the same picture with three more tries, and a button to keep the title card the article has. The email about a failed picture links there.

## 1.3.0

- Added: a slot can be deleted on the calendar, beside skipping it: it leaves the calendar and its plan, where skipping keeps it on the calendar to open again. A slot of the plan's own days and times is skipped at that date and time alone, listed in the plan's "Skip these dates and times"; a one-off slot leaves the plan's one-off slots. Adding a slot at that moment brings it back.
- Fixed: the Activity tab named the slot changes you make (planned, added, moved, skipped) by their codes.

## 1.2.0

- Added: pictures made by AI, through the AI provider in WordPress's Settings → Connectors (Google's Gemini or OpenAI; WordPress 7.0 and later). Claude describes one scene for each article, and the website has the picture made in the background, in your style, with its own rules after Claude's words (no people unless you allow them, no screens, words or logos), cropped to 1200 × 630, captioned as made with AI and counted against a monthly limit. Choose it as the image option, or from the Media Library when no picture fits; the article has a title card until the picture is ready.
- Added: an email when a picture couldn't be made after three tries, and once a month when the month's limit is reached.
- Fixed: the settings and the search-media tool said Claude searches the Media Library by alt text; it searches titles, captions and descriptions.
- Changed: the call to action's page is a choice: a page on your website (its path, as before) or another website's address, such as your plugin's page on WordPress.org or your shop, each with its own field. An address typed without https:// gets it, and a path without its first "/" is read as one.
- Added: OpenAI's GPT Image models are asked for a quality you choose on the SEO and images tab: Medium unless you change it, as OpenAI bills by quality and its own choice is often High, about four times the price. They're asked for JPEGs, which OpenAI makes faster, and given up to two and a half minutes.
- Added: the SEO and images tab names the model your pictures are made with. The model you choose is the one used, even with a second provider set up that makes another shape.

## 1.1.0

- Fixed: Claude couldn't connect on a website with WP Fastest Cache ("Couldn't register with … sign-in service"): the cache plugin added a comment after the sign-in documents, so they were no longer JSON. They are now left as they are.
- Added: from the Media Library, an article Claude found no picture for gets a title card instead of no featured image; a picture chosen later takes its place, and the card is deleted.

## 1.0.0

- Content plans, each with its own schedule: every day, days of the week, dates of the month or "the first Monday", at set times in the website's time zone and right across daylight-saving changes, with start and end dates, dates to skip and a few minutes' variation.
- Twelve website-type presets (software, online store, local business, events, news, health, money or law, and more) that fill in a voice, cautions and an article mix.
- The writing brief: the website, its voice and readers, the rules every article follows, the focus keywords already used, Search Console's "almost there" searches and the open slots, never more than one run may write.
- Claude learns the brand's voice and its readers: a proposed voice guide and reader groups, used once the owner accepts them; each article is written for one reader group at a stage, in turn.
- Claude's tools: get-brief, search-site, get-search-performance (through Site Kit by Google), get-keyword-ideas, get-site-samples, save-voice-guide, save-audience-profile, save-words-facts, save-keyword-ideas, search-media, reserve-slot, submit-post, revise-post and skip-slot (and, with skills on, get-content-audit, save-skill and get-owner-answers), and a "Write the scheduled posts" prompt.
- Articles arrive as structured sections, are built from WordPress's own blocks, and are checked before filing: length, headings, internal links, sources, the call to action, words never to use, machine-sounding phrases, search titles and descriptions, alt text and closeness to existing posts.
- Review modes: publish at the slot, schedule and email me, hold for my approval, or draft only; approval from the Dashboard, moving a late article to the plan's next free slot.
- A focus-keyword register: never two articles for one keyword, keywords SEO plugins store included.
- The owner's keyword list: pasted, or imported from Ahrefs, Semrush and Google Keyword Planner exports.
- SEO fields for Yoast SEO, Rank Math, SEOPress, All in One SEO, The SEO Framework and Slim SEO; a description tag and BlogPosting structured data when nothing else prints them.
- Title cards drawn on the website in the brand's colours, as each article's featured image.
- When an article goes live: the page caches of the article and the pages that list it are cleared, and IndexNow is told if the owner turns it on.
- Emails: an article scheduled, waiting or live, a slot coming up empty, a run's problems, or one weekly summary.
- Skills: a content style skill from a deep audit of the website's content and a research skill, built by Claude and accepted by the owner, Claude's questions answered on a form, each downloadable as a Claude skill.
- The setup guide in eight steps, with the scheduled task's prompt and a recommended frequency; the Activity tab; "Only Claude may connect".
- A watch every 15 minutes: scheduled articles WordPress's scheduler missed are published, and stuck articles and empty slots reported.
- "Generate with Claude" for the voice guide, the reader groups, the words and facts, and keywords: Claude researches the website, its market, what's trending and its competitors, and the proposal waits for the owner's acceptance; a warning first that the research uses a large share of the Claude plan's session.
- Calendars, on the Dashboard for every plan and in each plan on the Plans tab: every slot pinned on its day, coloured by what it holds (published, scheduled, written, Claude writing, planned, open, skipped); a day's slots below it, to plan for Claude, move or skip, and a slot to add on any day ahead.
- Slots the owner changes: planned for Claude (a topic, a focus keyword, notes), moved, skipped, or opened again; one-off slots in a plan; a change that crosses Claude's work in that moment says so.
- An article a stopped run left needing changes comes first in the next run's brief.
- Every screen in WordPress's own settings layout, across the screen's full width and on a phone; the call to action's page typed as a path on the website.

## 0.1.0

- First version: the MCP server, its OAuth sign-in (Claude's published identity, or registration for other apps), the approval page, and the Connect Claude guide with its checks.
