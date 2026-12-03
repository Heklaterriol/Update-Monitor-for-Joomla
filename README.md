# Update Monitor for Joomla

**Know what needs updating, and what is dangerous, before anyone else does.**

Joomla shows pending updates only when somebody looks. Update Monitor for Joomla looks for you, every day: Joomla itself, your extensions and your language packs. It flags security fixes, warns about known vulnerable extensions and outdated PHP, and tells the right people by email, Slack, Teams, Discord, Telegram or webhook.

It never installs anything. You decide when to update.

## What you get

- **One glance:** a dashboard and a home-screen module with Joomla status, open updates, security updates and findings
- **Security first:** severity from extension changelogs, the public list of vulnerable Joomla extensions, end-of-life warnings for PHP, database and Joomla
- **Alerts that matter:** thresholds by severity, different recipients for Joomla and for extensions
- **Nothing forgotten:** reminders, weekly or monthly reports, and a warning if the daily check stops
- **Proof of progress:** history, time to fix, overdue marks
- **Calm:** ignore an update with a note and an expiry date

## Requirements

Joomla 5 or 6 · PHP 8.1 or newer · MySQL or MariaDB · working Joomla mail settings

## Quick start

1. **Install.** *System → Install → Extensions*, upload `pkg_updatemonitor.zip`.
2. **Schedule.** Open **Scheduled Tasks** in the System menu, click *New*, choose **Update Monitor for Joomla: check for updates**, set the interval to daily, save.
3. **Make sure Joomla's scheduler runs.** Either enable the *Lazy Scheduler* (works when your site has visitors), or, better, let a cron job run `php /path/to/joomla/cli/joomla.php scheduler:run` every 5 minutes. With cron, also enter your **Site URL** under *Options → General* so that links in messages are right.
4. **Open the monitor.** *Components → Update Monitor for Joomla*. A first check starts at once; the result appears on the dashboard.
5. **Test.** Press **Send test mail**.

Mails go to every Super User who has *Receive System Emails* switched on in their profile.

---

# Manual

## The dashboard

- **Joomla card:** shows the pending Joomla update (with its version step and severity) or confirms you are up to date.
- **Counters** (click one to open its list): open updates; security updates (fixes for known security problems); security risks (dangers that exist without any update, see Security checks); ignored updates; updates resolved in the last 30 days.
- **Red banner:** an installed extension appears on the list of vulnerable extensions. Act on this first.
- **Yellow or red banner:** the daily check has stopped running. It names likely causes, such as a disabled task or a missing cron job.
- **Buttons:** *Run check now*, *Send test mail*, *Send test message to channels*.

Opening the monitor starts a check automatically (at most once a minute, never sends messages).

The same overview appears as a module on the Joomla home screen. You can move or remove it in the list of Administrator Modules.

## Updates

The **Updates** tab lists everything open, Joomla first, then by severity.

| Mark | Meaning |
|---|---|
| **Critical, High, Medium, Low** | Security fix, with the level the extension author states |
| **Security (level unknown)** | Author mentions a security fix but gives no level |
| **Patch / Minor / Major** | Size of the version step. Patch: usually fixes. Minor: new features, test first. Major: may break things, test on a copy. |
| **Overdue** | Open longer than your target for this severity |

Security information exists only if the extension author publishes it. No mark does not mean "safe".

### Ignoring an update

Choose **Ignore…**, add a note and, if you like, a date. Without a date the update stays ignored until it is installed or replaced by a newer version. With a date it becomes open again after that day and is reported like a new one. Ignored updates are not mailed, reminded or counted; find them under *Ignored*, where you can edit or end the ignore.

## Security checks

This tab shows risks that no update announces. At the bottom, as plain information, it also lists extensions Joomla cannot check for updates (no update server, or one that cannot be reached); that is not a warning.

| Check | Shows |
|---|---|
| **Vulnerable extensions** | Installed extensions whose version is affected according to the public Joomla list of vulnerable extensions, even if no update exists. Each finding names the list entry it is based on. Entries without a clear version range are not judged and stay hidden unless you ask for them |
| **End of life** | PHP, database server or Joomla that no longer gets security fixes, or will within 180 days |
| **Disabled but outdated** | Switched-off extensions with a pending update. They are still on your server. |

New vulnerable-extension and end-of-life findings are announced once.

## Notifications

**Email and channels** are sent when

- a new update appears,
- a known update becomes more severe,
- an update stays open longer than the reminder interval (default 7 days),
- a new security finding appears,
- a weekly or monthly report is due.

Each message lists the new updates first and all other open updates below, with Joomla in its own block.

### Channels

Set up under *Options → Channels* (the **Options** button in the toolbar). Leave a field empty to switch the channel off.

| Channel | What to enter |
|---|---|
| Slack | Incoming webhook URL |
| Microsoft Teams | URL of a Workflows webhook |
| Discord | Channel webhook URL |
| Telegram | Bot token and chat ID |
| Webhook | Any HTTPS address that accepts JSON; optional secret for a signature header |

Choose which events go to channels, then press **Send test message to channels**.

### Rules

*Options → Rules* controls who is told what.

- **Threshold:** notify about all updates, only security updates, or only security updates from a chosen severity upwards (Low up to Critical). Each message still lists every open update.
- **Recipients per kind:** separate lists for Joomla updates, extension updates, security findings and reports. Empty means the default recipients. Write `@superusers` to include the Super Users.
- **Switches:** decide separately whether manual and scheduled checks may send messages.

## History and statistics

- **History:** every update from first sighting to resolution, with the time it was announced. It is resolved when the new version is installed, the extension is removed, a newer version replaces it, or the update disappears from the server.
- **Statistics:** how fast updates are installed: median, average and longest time per severity, share fixed within target, oldest open updates, last six months. Targets in days (defaults: critical 2, high 7, medium 30, low 90, no security info 60) are set under *Options → Remediation targets*.
- **Activity log:** what the monitor did and when. Old entries are removed automatically; you can also clear it.
- **Update servers:** the update sources Joomla knows about, and when each was last checked.

## Options at a glance

| Where | What you can set |
|---|---|
| General | Site URL, search for updates before each check, security info from changelogs, warning when checks stop, maximum age of the last check, check when opening the monitor |
| Notifications | Send mail after manual or scheduled checks, recipients, reminder interval |
| Rules | Severity thresholds, recipients per kind |
| Channels | Slack, Teams, Discord, Telegram, webhook, events |
| Status reports | Weekly and monthly reports |
| Retention | Automatic cleanup, how long log and history are kept |
| Remediation targets | Days per severity |
| Security checks | Which checks run, when a server counts as not checked |

## Troubleshooting

| Problem | What to do |
|---|---|
| Dashboard says no check has run | Press *Run check now*, then open the *Activity Log* |
| Banner says checks are not running | Is the task enabled and Joomla's scheduler or cron actually running? The banner names the likely cause |
| No emails | Press *Send test mail*. Check Joomla's mail settings and that a Super User has *Receive System Emails* on |
| Links in messages point to the wrong address | Enter the **Site URL** in the options |
| No severity shown | The extension author publishes no security information |
| An expected vulnerable extension is missing | The list matches by name; the extension may be named differently |

## Privacy and safety

- Nothing is installed or changed automatically.
- The monitor contacts your extensions' update servers, as Joomla does, the public list of vulnerable extensions at extensions.joomla.org and endoflife.date for support dates. None of these receives data about your site.
- Channels receive the notification text you chose to send, nothing else.
- Webhook URLs and tokens are stored in the options like passwords. Use a separate one for each site.

## Uninstall

*System → Manage → Extensions*, remove **Update Monitor for Joomla**. This deletes the monitor's data. Remove the scheduled task yourself.

## Licence

GNU General Public License v2 or later.
