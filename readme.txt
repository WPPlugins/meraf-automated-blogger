=== MERAF Automated Blogger ===
Contributors: qrsvp
Tags: ai, blog, mcp, content, seo
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.2
Requires Plugins: mcp-adapter
Stable tag: 2.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Keeps your blog going on a schedule: Claude, OpenAI or Gemini researches and writes each article, and your website publishes it on time.

== Description ==

MERAF Automated Blogger keeps your blog going on a schedule, with Claude doing the research and the writing in your own Claude account.

You set when articles go out, what your website is about, how it sounds and who it's for. Each time Claude runs, it reads your website's brief and chooses a keyword worth writing for. It studies the pages that rank for that keyword, writes the article and hands it to your website. Your website checks it against your rules, builds it from WordPress's own blocks and files it as you choose: scheduled for its slot, sent to you first, or kept as a draft.

The plugin never holds your Claude login: Claude connects to your website, not the other way round. You add your website to Claude as a custom connector and approve it once. A scheduled task in Claude then runs the writing for you, even while your computer is off. Nothing beyond your Claude plan is paid for.

Prefer OpenAI or Google's Gemini, or have no Claude plan? Choose your AI provider in Settings: OpenAI, Google Gemini, or Claude with an Anthropic API key. Your website then writes by itself, through WordPress's own AI Client and the key you add in Settings → Connectors, with the same brief, the same checks and the same review modes. The plugin's tab for your provider walks you through it, and your provider bills you for what it uses.

= Plans and schedules =

* One or more content plans, each with its own schedule: every day, days of the week, dates of the month or "the first Monday", at the times you list, in your website's time zone and right across daylight-saving changes.
* Start and end dates, dates to skip, and a few minutes' variation if you like.
* Each plan has its own topics, categories, tags, article types, length, language, author, review mode and instructions.
* Calendars pin every slot on its day: one on the Dashboard for all your plans, and one in each plan. Choose a day to plan its slots for Claude (a topic, a focus keyword, notes), move, skip or delete them, or add a slot.

= Writes for your readers, in your voice =

* Presets for twelve kinds of website, from software and online stores to local businesses, news, and health, money or law. Each fills in a voice, cautions and an article mix you can change.
* "Generate with Claude" (or OpenAI, or Gemini) for your voice guide, your readers, your words and facts, and your keywords: your AI studies your website, your market, what's trending and your competitors, and proposes. Nothing is used until you accept it.
* Each article is written for one reader group at a stage (just learning, comparing options, ready to choose), and the groups take turns.
* Words to use and never to use, the facts Claude may state about you, the claims it never makes, and an editable list of phrases that sound machine-written.

= Keywords that can rank =

* Focus keywords from Search Console (through Site Kit by Google), your own keyword list (pasted, or an export from Ahrefs, Semrush or Google's Keyword Planner), and Claude's research.
* A register that refuses a second article for the same keyword, including keywords your SEO plugin already has.

= Checked before anything is published =

* Length, headings, internal links (each one looked up as a published page), sources, the call to action, your words and phrases, titles and descriptions for search results, alt text, and closeness to your existing posts.
* No invented statistics, quotes, reviews or experiences: facts come from sources or from you.
* An article with a problem waits as a draft until it's fixed; nothing with a problem is ever scheduled.

= Publishing your way =

* Publish at the slot; schedule and email you first; hold for your approval; or draft only.
* The SEO title, meta description and focus keyword go to Yoast SEO, Rank Math, SEOPress, All in One SEO, The SEO Framework or Slim SEO.
* Images: none; chosen from your Media Library, with a title card when none fits an article; or a title card drawn on your website in your colours, 1200 × 630 pixels, with no outside service.
* When an article goes live: your page cache is cleared for it and the pages that list it, and, if you turn it on, search engines are told through IndexNow.
* Emails when an article is scheduled or live, when a slot comes up empty, or when a run has a problem; or one weekly summary.

= What you need =

* WordPress 6.9 or later, and the MCP Adapter plugin, WordPress.org's own (WordPress offers to install it).
* HTTPS and pretty permalinks, and WordPress's scheduler running (a real cron job is best).
* A Claude account. Custom connectors come with every Claude plan; scheduled tasks come with the paid plans.
* Or, to write with OpenAI, Google Gemini or Anthropic's API instead: WordPress 7.0 or later, the provider's plugin from WordPress.org (AI Provider for OpenAI, for Google or for Anthropic) and your API key in Settings → Connectors. Your provider bills you for what each article uses.

= MERAF Automated Blogger Pro =

Everything above is free and works on its own, with no limit on plans or articles. MERAF Automated Blogger Pro, a separate plugin from merafsolutions.com, adds:

* Pictures made by AI: a picture for each article, from a scene your AI describes, made by your provider in WordPress's Settings → Connectors (Google's Gemini or OpenAI), in your style, cropped for link previews and captioned as made with AI; "Make a new picture" in the post editor.
* Research again on a schedule: the research behind your keyword ideas, words and facts, readers and voice guide done again every week to every six months, saved within your rules or waiting for your approval; Run now.
* Skills: a content style skill and a research skill Claude builds from your website, given to every run and downloadable as Claude skills.

See https://merafsolutions.com/product/meraf-automated-blogger-pro/

= For your own website =

The plugin is for writing your own website's articles, under your own name. It isn't for networks of websites that pose as independent, for invented authors or reviews, or for publishing more than you would stand behind: your AI provider's usage policy (Anthropic's, OpenAI's or Google's) and search engines' spam policies apply.

== Installation ==

1. Install and activate the plugin. WordPress installs the MCP Adapter with it.
2. Open Posts → Automated Blogger. The Dashboard lists what's left to set up, each step with its button.
3. Describe your website on the Writing tab, add a plan on the Plans tab, then follow Connect Claude.

== Frequently Asked Questions ==

= Does it use my Claude login? =

No. Claude connects to your website, not the other way round. You approve the connection on your website, and the plugin gives Claude a token for its own MCP server only.

= What does Claude get from my website? =

Your settings for the plugin, your website's published titles and addresses, its own published words when you ask Claude to learn your voice, your keyword list, and, if Site Kit by Google is connected, Search Console's totals. Never anything about your visitors.

= Can Claude change or delete my content? =

No. Claude's tools put articles into your plan's slots and change only the plugin's own articles that aren't published yet. No tool deletes anything, changes settings, uploads files or adds users. Claude's connection opens the plugin's own MCP server only, and while Claude works through it, it can't install or change plugins, themes or users, whatever your own account may do.

= Can it make pictures? =

It gives each article a title card drawn on your website in your colours, 1200 × 630 pixels (the size link previews use), with no outside service; or Claude chooses a picture from your Media Library, with a title card when none fits. Choose on the SEO and images tab.

Pictures made by AI, through the AI provider you set up in WordPress's Settings → Connectors, come with MERAF Automated Blogger Pro.

= Can I use OpenAI or Google Gemini instead of Claude? =

Yes. In Posts → Automated Blogger → Settings, choose your AI provider: OpenAI, Google Gemini, or Claude with an Anthropic API key. The tab after Skills becomes "Connect OpenAI" (or Gemini, or Anthropic) and walks you through it: install the provider's plugin from WordPress.org, make an API key, add it in WordPress's Settings → Connectors (the key stays with WordPress; this plugin never sees it), choose a model, and test the connection.

Your website then writes by itself: every 15 minutes WordPress's scheduler looks for slots within your plans' write-ahead days, and your provider chooses a keyword, researches it with its web search, and writes; the website checks the article as it checks Claude's, opens each source it cites, sends back what needs fixing, and files it by your review mode. Your provider bills you for what it uses: an article is four to six requests. A monthly limit of articles keeps the bill predictable. "Generate with OpenAI" (or Gemini) works the same way for your voice guide, readers, words and facts, and keywords.

= Does the research behind my voice, readers and keywords go out of date? =

Each article researches the web for its own keyword when it's written, so your articles follow the news either way. To bring your voice guide, readers, words and facts or keyword ideas up to date, press its Generate button: your AI researches it again, and the result waits for you to accept it. MERAF Automated Blogger Pro can do it for you on a schedule.

= Does it show ads? =

No ads. It mentions MERAF Automated Blogger Pro in four places, only to people who can install plugins, and never once Pro is installed: "Get Pro" in its row on the Plugins screen, one row on the SEO and images tab, one card on the Settings tab, and one bar on its screen that you can close for good. The links carry no tracking. To hide them all, add `add_filter( 'meraf_blogger_show_upgrade_prompts', '__return_false' );` to your theme's functions.php or a small plugin.

= Can I use another AI app? =

Any app that speaks MCP and signs in with OAuth can connect, such as Claude Code. The setup guide is written for Claude, and you can allow Claude only.

= What happens if Claude reaches a usage limit? =

The run stops where it is, and nothing is published late. A slot Claude reserved opens again after six hours; an article it sent with problems waits as a draft, and the next run fixes it first. A slot whose time passes with nothing in it stays empty, and the plugin emails you when a slot within 12 hours has nothing yet.

= Can I change a slot? =

Yes. On the Dashboard's calendar, or a plan's on the Plans tab, choose the day: plan a slot for Claude, move it, skip it, delete it, or add one. A skipped slot stays on the calendar, to open again; a deleted one leaves the calendar and its plan. An article already written is changed in the editor, like any post.

= Will my articles rank? =

Nothing can promise a ranking. The plugin helps Claude choose keywords with real demand where your website can compete, and write something more useful than what ranks now.

== Screenshots ==

1. The Dashboard: where things stand, and every plan's articles on one calendar, published, scheduled or still open.
2. An article the plugin wrote for QRSVP's blog, as readers see it in Twenty Twenty-Five: its picture, key takeaways and contents.
3. Settings: choose who writes, Claude in your own Claude account, or OpenAI, Google Gemini or Claude with an API key.
4. Connect Claude: your website checks what Claude needs, then a few steps add it to Claude as a custom connector.
5. A plan's schedule: the days and times, in your website's time zone, with dates to skip, extra slots and how far ahead to write.
6. Writing: what your website offers, who it's for, and how its articles sound.
7. Keywords: how each article's focus keyword is chosen, and your keyword list.
8. Activity: each step your AI provider takes, and what your website does by itself, newest first.

== External services ==

The plugin calls these outside services, only in these cases.

1. Client identity documents. When an AI app connects and identifies itself by a Client ID Metadata Document, as Claude does, the plugin fetches that document from the address the app gives, for example on claude.ai, only when you, signed in as an administrator, choose Allow on the approval screen for that connection: never before, and never when you choose Don't allow. With "Only Claude may connect" on, only Claude's (claude.ai, claude.com) is ever fetched. It's the app's public description: its name and the addresses it may return to. The request carries nothing about your website's content or its visitors, and the document is kept for a day.

2. IndexNow, only if you turn it on (SEO and images tab). A minute after an article goes live, the plugin sends its address and the addresses of the pages that list it, with your website's IndexNow key, to https://api.indexnow.org/indexnow, which tells the search engines taking part (Bing, Yandex, Seznam, Naver, Yep). IndexNow's terms: https://www.indexnow.org/terms

3. Your AI provider, only if you choose OpenAI, Google Gemini or Anthropic as the AI provider that writes (Settings). For each article and each proposal you ask for, the website sends, through WordPress's own AI Client, with the key you gave it in Settings → Connectors: your settings for this plugin (your website's description, voice, readers, words and facts, the call to action), your website's published titles, addresses and own words, your keyword list, Search Console's totals if Site Kit is connected, and the research and article the provider wrote before. Nothing about your visitors is sent. The provider's terms apply: for OpenAI, https://openai.com/policies/terms-of-use and https://openai.com/policies/privacy-policy; for Google, https://ai.google.dev/gemini-api/terms and https://policies.google.com/privacy; for Anthropic, https://www.anthropic.com/legal/commercial-terms and https://www.anthropic.com/legal/privacy.

4. The pages an article cites, only when your AI provider writes it (above). Before the article is filed, your website opens each source address the article lists (at most 12, a HEAD request, then a GET where HEAD is refused) to check it exists; the request carries nothing but the address and WordPress's usual user agent.

When Claude uses the plugin's tools, it reads what those tools return (see "What does Claude get from my website?"). That is sent to Anthropic as part of your use of Claude, under Anthropic's terms (https://www.anthropic.com/legal/consumer-terms) and privacy policy (https://www.anthropic.com/legal/privacy). Search Console's numbers come through Site Kit by Google, on your website: the plugin never contacts Google itself.

== Changelog ==

= 2.0.4 =
* Fixed: accepting, adding, replacing or discarding a proposal (the voice guide, reader groups, words and facts, keywords) could act on a newer one that arrived while you were reading. It now acts on the proposal the page showed, and if a newer one came, nothing changes and you're asked to read it first.
* Fixed: a flood of app registrations could fill the plugin's 1,000 places and turn every new app away for a month. When full, registrations that never connected make room, and the Activity tab records at most 20 registrations an hour.
* Changed: the connection screen names an app whose publisher it doesn't know as "an app that calls itself …", with where it sends you back, and its lists say exactly what a connection may read and change.
* Changed: while Claude works through its connection, what it saves goes through WordPress's own HTML filter, as the website's own writer always has.
* Fixed: the article checks and the keyword register could name another person's unpublished post to Claude; it's now "an unpublished post on this website".
* Fixed: learning the website's voice could read the front page even when it was unpublished or had a password.
* Fixed: a malformed app registration wrote PHP warnings to the debug log.
* Changed: connection requests waiting for an answer are limited for everyone together as well as per network, so a flood can't fill the database.
* Changed: a refresh token used twice at once still works, as Claude needs, but no more than that.
* Fixed: deleting the plugin with "Remove data" on a multisite network cleaned only one site; each site's own choice now applies, and the choices you made on its screens go too.
* Fixed: a settings field sent as a list wrote a PHP warning to the debug log.
* Changed: when no return address was asked for, the connection screen says you'll go back to the address the app's description names, rather than guessing one.

= 2.0.3 =
* Fixed: opening a connection's approval screen read the app's published description at once, so a link opened by a signed-in administrator could make your website fetch and store one an attacker named. The screen now reads only what your website already has, names an app it hasn't read yet by its publisher's address, and says that choosing Allow reads it. Don't allow reads nothing.
* Fixed: a connection's token could sign in outside the MCP server, on admin-ajax.php, admin-post.php and the comment form, when the address named the MCP server's route, and act there with the rights of the administrator who approved it. It now signs in on the MCP server alone.
* Fixed: a shortcode written in an article's text, such as [gallery], ran when the article was shown, so a web page Claude read while researching could put a form or a list on your article. Square brackets in articles are now always shown as text.

= 2.0.2 =
* Fixed: a proposed fact whose source named two pages, or had a note beside its page, was saved as one broken address with its spaces taken out, and an address with encoded characters (a page whose address has accents, for instance) lost them when your facts were saved. Each page a fact names is now kept as an address of its own, and anything else in its source is left out.
* Fixed: a connection's access token could reach the website's other REST routes, through the MCP server's address naming another route, with the rights of the administrator who approved it. It now signs in on the plugin's MCP server only, and any other route refuses it.
* Changed: while Claude works through its connection, it can't install, change or remove plugins, themes or users, update WordPress or its files, or import and export, whatever the administrator who approved it may do.
* Changed: an app's published identity document is fetched only once an administrator opens the approval screen for its connection. The public sign-in address only passes the request on, and with "Only Claude may connect" on, no other app's host is ever asked.

= 2.0.1 =
* Changed: the plugin's author is QRSVP Team (qrsvp.pro), and it's published under QRSVP's WordPress.org account.

= 2.0.0 =
* Changed: pictures made by AI (with "Make a new picture" and Try again), research again on a schedule (with Run now) and skills are now MERAF Automated Blogger Pro's, a separate plugin from merafsolutions.com. Everything else stays free, with no limit on plans or articles; what those parts made and stored stays, and is used again with Pro.
* Changed: an article's image is none, from the Media Library (a title card when none fits) or a title card. A website or plan set to pictures made by AI keeps that choice, shown as not available now, and its articles get title cards.
* Added: where MERAF Automated Blogger Pro is mentioned: Get Pro in the plugin's row on the Plugins screen, one row on the SEO and images tab, one card on the Settings tab and one bar you can close for good; only for people who can install plugins, never with Pro installed, with no tracking, and all hidden by the meraf_blogger_show_upgrade_prompts filter.
* Changed: the hooks other plugins build on are at version 2 (MERAF_BLOGGER_API_VERSION), with MERAF_Blogger_Admin::hook() for their own scripts and styles.
* Changed: the WordPress.org listing shows eight screenshots, all of the free plugin.

= 1.9.0 =
* Changed: pictures made by AI, research again on a schedule and skills each reach the rest of the plugin through its hooks, ready for MERAF Automated Blogger Pro; what they do is unchanged.
* Added: hooks for other plugins to build on, with MERAF_BLOGGER_API_VERSION and meraf_blogger_loaded: settings and their sections, image modes, an article's fields and checks, its featured image, the brief, proposals, the watch, MCP tools, tabs, the Dashboard, the SEO and images and Settings tabs, Help and Activity.
* Fixed: saving a tab kept only the settings known at that moment; a setting the plugin doesn't know now (another plugin's, while it's deactivated) is kept as stored, and an image option nothing offers now stays chosen, showing as "not available now" and giving articles a title card.
* Changed: an entry on the Activity tab that no part names reads in plain words instead of its code.

= 1.8.2 =
* Fixed: the check for symbols many fonts lack used mb_ord(), which WordPress itself provides only from 7.1 while the plugin works from 6.9 (Plugin Check's error); it reads each character's code itself now.

= 1.8.1 =
* Added: the plugin's icon in Easy Updates Manager's plugin list, where it showed a grey plug, until WordPress.org lists the plugin and gives its own.

= 1.8.0 =
* Added: View details on the Plugins screen, as WordPress.org shows it: the description, installation, FAQ, ten screenshots and the changelog, under the plugin's banner. It reads the plugin's own readme and pictures, sends nothing anywhere, and gives way to WordPress.org's own page once the plugin is listed there.

= 1.7.4 =
* Added: “Make a new picture” in the post editor, under an article's featured image: a new picture made by AI from the article's picture description (change it first if you like), in your picture style, as when the article was sent. It says what it's made with and what it costs before you press it, asks first, keeps the picture before in your Media Library, and shows the new one when it's ready. A live article's cached pages are cleared when its picture changes.

= 1.7.3 =
* Added: an open slot your AI provider can't write yet says when it can: "Claude can write it from November 21, 2026 9:00 am (3 days ahead)". A run writes only the slots within each plan's "Write ahead" days, so a slot further out waits, while another plan's slots may be written first. It shows on the calendar, in each plan's slots, and on a closed plan's next slot.
* Fixed: with OpenAI, Gemini or Anthropic's API chosen, the calendar, the Plans tab and each plan's settings named Claude ("Open: Claude writes it…", "Plan it for Claude"); they name your AI provider now, and the Plans tab says how your website keeps up by itself (every 15 minutes, at most "Most articles per run" in any four hours), with a warning when your plans need more, or more a month than your limit, instead of advice for Claude's scheduled task.
* Added: the Activity tab shows 20 entries a page, with how many there are and links to each page; Screen Options, at the top right of that tab, sets your own number.
* Added: Help, at the top right of every tab: how the plugin works, what the tab you're on is for and what its options mean, getting started, the words it uses, troubleshooting, and what it costs, worded for your AI provider, with links to your setup steps, the Activity tab, Settings and your provider's own help.

= 1.7.2 =
* Changed: articles use ordinary characters only. The writing rules ask for letters, numbers and punctuation (in any language) and currency signs, a list for a checklist and Yes or No in a table; a symbol many fonts don't have, such as ☐ ✓ ★ or an emoji, is a problem your website names, with where it is, so it's fixed before the article is scheduled instead of showing as an empty box.

= 1.7.1 =
* Fixed: on a phone, the tables on the Keywords and Activity tabs scroll sideways in their own box, each column with room to read, instead of squeezing their words a few letters to a line.

= 1.7.0 =
* Added: Run now, beside Save under Settings → Research again on a schedule: tick the parts to research again (keyword ideas, words and facts, reader groups, voice guide) and select Run, whether the schedule is on or not. What it brings back is only what's new, and waits for your approval or is saved within your rules, as you chose. With an API key your website starts it at once in the background; with Claude in your Claude account, Run opens a new Claude chat with the request typed, and one chat does every part you ticked, or you leave it to your scheduled task's next run. The card says what's being researched or waiting for Claude, with Open Claude.

= 1.6.1 =
* Changed: on the Plans tab each plan is a card that opens and closes: closed, it shows the plan's name, whether it's on, its schedule, its articles a week and its next slot; select it and it slides open on its calendar and buttons. The only plan, and the plan you just saved or switched, open by themselves, so several plans no longer make a long page.

= 1.6.0 =
* Added: research again on a schedule (Settings). The research behind your keyword ideas, words and facts, reader groups and voice guide is done again, the parts you tick, every week to every six months, one part a day at most, keyword ideas first. With an API key your website asks your AI provider; with Claude in your Claude account, the next run of your scheduled task does it after its articles, so your task needs no change. Before you turn it on, a modal says what it costs.
* Added: what scheduled research brings back waits for your approval, or is saved automatically, within your rules. Keywords and lines are only added, never one you deleted, and keywords already in your list keep your priority. A voice guide or reader groups you wrote, changed or restored wait for you instead, and so do new readers that leave out a group one of your plans writes for. The Writing tab offers Restore the previous version. An email each time (Settings → Emails).
* Changed: reader groups proposed again keep their place in your plans, even under a new name.
* Changed: under each Generate button, when that part is next researched on a schedule.
* Changed: keyword proposals, asked for or scheduled, leave out keywords already in your list or that you deleted from it, however they're written ("QR RSVP" and "qr-rsvp" are one).
* Added: scheduled research is given what your website has saved and brings only what is new and unique: no keyword or close variant you have, no line that says what yours already say. Research that finds nothing new leaves nothing waiting and sends no email. Its words and facts can only be added to yours, never replace them.
* Changed: words and facts are compared ignoring case, punctuation and the source page, so the same line isn't added twice.

= 1.5.1 =
* Fixed: with OpenAI, Gemini or Anthropic's API, your website's writer often went without Search Console's numbers: Site Kit by Google gives them only to someone signed in, and the writer works in the background. It now uses the numbers last read while you or Claude were signed in (when Claude connects, when you press Write now or open the plugin's screens), for up to 14 days, and the Keywords tab says when they were last read.

= 1.5.0 =
* Added: choose your AI provider in Settings: Claude in your Claude account (as before), OpenAI, Google Gemini, or Claude with an Anthropic API key. With an API key your website writes by itself, from WordPress's scheduler, through WordPress's own AI Client and the key in Settings → Connectors (WordPress 7.0 and later), with the same brief, checks, review modes and emails as Claude's runs.
* Added: the tab after Skills follows your AI provider ("Connect OpenAI", "Connect Gemini", "Connect Anthropic"): its checks, each with the button that fixes it, the setup in steps (the provider's plugin, an API key, Settings → Connectors, the model and a monthly limit), Test the connection, what it's writing now with Stop, Write the next article now, and what it costs and what is sent.
* Changed: "Generate with Claude" is named after your AI provider; with OpenAI, Gemini or Anthropic's API, your website asks it in the background and the proposal appears on the page as Claude's does.
* Added: before an article your AI provider wrote is filed, your website opens each source it cites; one that doesn't exist goes back to be fixed.
* Added: a monthly limit of articles written through your website (30 unless you change it), with one email when it's reached, and an email when an article couldn't be written after three tries.
* Changed: while another AI provider writes, a Claude run that still connects is told so and writes nothing, so nobody pays twice.
* Fixed: the Activity tab showed words and facts proposed, keywords proposed and a proposal asked for by their codes.
* Fixed: deleting the plugin with "Remove data" ticked left the keyword proposal and the requests waiting for a proposal behind.
* Fixed: a picture that couldn't be saved on the server left its temporary file behind.
* Fixed: through Claude's connection, Site Kit by Google refused Search Console's numbers on some websites, saying permissions were missing, though they had been granted.

= 1.4.0 =
* Added: a picture that couldn't be made can be asked for again. The Dashboard lists each article whose picture failed, with your provider's last answer, a Try again button that asks for the same picture with three more tries, and a button to keep the title card the article has. The email about a failed picture links there.

= 1.3.0 =
* Added: a slot can be deleted on the calendar, beside skipping it: it leaves the calendar and its plan, where skipping keeps it on the calendar to open again. A slot of the plan's own days and times is skipped at that date and time alone, listed in the plan's "Skip these dates and times"; a one-off slot leaves the plan's one-off slots. Adding a slot at that moment brings it back.
* Fixed: the Activity tab named the slot changes you make (planned, added, moved, skipped) by their codes.

= 1.2.0 =
* Added: pictures made by AI, through the AI provider in WordPress's Settings → Connectors (Google's Gemini or OpenAI; WordPress 7.0 and later). Claude describes one scene for each article, and the website has the picture made in the background, in your style, with its own rules after Claude's words (no people unless you allow them, no screens, words or logos), cropped to 1200 × 630, captioned as made with AI and counted against a monthly limit. Choose it as the image option, or from the Media Library when no picture fits; the article has a title card until the picture is ready.
* Added: an email when a picture couldn't be made after three tries, and once a month when the month's limit is reached.
* Fixed: the settings and the search-media tool said Claude searches the Media Library by alt text; it searches titles, captions and descriptions.
* Changed: the call to action's page is a choice: a page on your website (its path, as before) or another website's address, such as your plugin's page on WordPress.org or your shop, each with its own field. An address typed without https:// gets it, and a path without its first "/" is read as one.
* Added: OpenAI's GPT Image models are asked for a quality you choose on the SEO and images tab: Medium unless you change it, as OpenAI bills by quality and its own choice is often High, about four times the price. They're asked for JPEGs, which OpenAI makes faster, and given up to two and a half minutes.
* Added: the SEO and images tab names the model your pictures are made with. The model you choose is the one used, even with a second provider set up that makes another shape.

= 1.1.0 =
* Fixed: Claude couldn't connect on a website with WP Fastest Cache ("Couldn't register with … sign-in service"): the cache plugin added a comment after the sign-in documents, so they were no longer JSON. They are now left as they are.
* Added: from the Media Library, an article Claude found no picture for gets a title card instead of no featured image; a picture chosen later takes its place, and the card is deleted.

= 1.0.0 =
* Content plans, each with its own schedule: every day, days of the week, dates of the month or "the first Monday", at set times in the website's time zone and right across daylight-saving changes, with start and end dates, dates to skip and a few minutes' variation.
* Twelve website-type presets (software, online store, local business, events, news, health, money or law, and more) that fill in a voice, cautions and an article mix.
* The writing brief: the website, its voice and readers, the rules every article follows, the focus keywords already used, Search Console's "almost there" searches and the open slots, never more than one run may write.
* Claude learns the brand's voice and its readers: a proposed voice guide and reader groups, used once the owner accepts them; each article is written for one reader group at a stage, in turn.
* Claude's tools: get-brief, search-site, get-search-performance (through Site Kit by Google), get-keyword-ideas, get-site-samples, save-voice-guide, save-audience-profile, save-words-facts, save-keyword-ideas, search-media, reserve-slot, submit-post, revise-post and skip-slot (and, with skills on, get-content-audit, save-skill and get-owner-answers), and a "Write the scheduled posts" prompt.
* Articles arrive as structured sections, are built from WordPress's own blocks, and are checked before filing: length, headings, internal links, sources, the call to action, words never to use, machine-sounding phrases, search titles and descriptions, alt text and closeness to existing posts.
* Review modes: publish at the slot, schedule and email me, hold for my approval, or draft only; approval from the Dashboard, moving a late article to the plan's next free slot.
* A focus-keyword register: never two articles for one keyword, keywords SEO plugins store included.
* The owner's keyword list: pasted, or imported from Ahrefs, Semrush and Google Keyword Planner exports.
* SEO fields for Yoast SEO, Rank Math, SEOPress, All in One SEO, The SEO Framework and Slim SEO; a description tag and BlogPosting structured data when nothing else prints them.
* Title cards drawn on the website in the brand's colours, as each article's featured image.
* When an article goes live: the page caches of the article and the pages that list it are cleared, and IndexNow is told if the owner turns it on.
* Emails: an article scheduled, waiting or live, a slot coming up empty, a run's problems, or one weekly summary.
* Skills: a content style skill from a deep audit of the website's content and a research skill, built by Claude and accepted by the owner, Claude's questions answered on a form, each downloadable as a Claude skill.
* The setup guide in eight steps, with the scheduled task's prompt and a recommended frequency; the Activity tab; "Only Claude may connect".
* A watch every 15 minutes: scheduled articles WordPress's scheduler missed are published, and stuck articles and empty slots reported.
* "Generate with Claude" for the voice guide, the reader groups, the words and facts, and keywords: Claude researches the website, its market, what's trending and its competitors, and the proposal waits for the owner's acceptance; a warning first that the research uses a large share of the Claude plan's session.
* Calendars, on the Dashboard for every plan and in each plan on the Plans tab: every slot pinned on its day, coloured by what it holds (published, scheduled, written, Claude writing, planned, open, skipped); a day's slots below it, to plan for Claude, move, skip or delete, and a slot to add on any day ahead.
* Slots the owner changes: planned for Claude (a topic, a focus keyword, notes), moved, skipped, deleted, or opened again; one-off slots in a plan; a change that crosses Claude's work in that moment says so.
* An article a stopped run left needing changes comes first in the next run's brief.
* Every screen in WordPress's own settings layout, across the screen's full width and on a phone; the call to action's page typed as a path on the website.

= 0.1.0 =

* First version: the MCP server, its OAuth sign-in (Claude's published identity, or registration for other apps), the approval page, and the Connect Claude guide with its checks.
