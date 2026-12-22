# Stand

End-to-end checks of the package on a throwaway Joomla with a MySQL of its own, in a temporary folder. No other site and no other database of the machine is touched.

## stand.sh

`stand.sh` does steps 1–4 below:

    PHP=<php> MYSQLD=<mysqld> MYSQL=<mysql> LANGS=<a Joomla 6 site with ru-RU and uk-UA> \
      tests/stand/stand.sh setup <stand> <Joomla_6.x.y-Stable-Full_Package.zip>
    tests/stand/stand.sh up <stand>
    tests/stand/stand.sh down

`setup` makes a new stand and leaves it running; `up` starts a stand made before; `down` stops the running one. The programs come from `PHP`, `MYSQLD`, `MYSQL` (by default `php`, `mysqld`, `mysql` in `PATH`). `LANGS` is only read; without it the stand has English only, and the checks of the Russian and Ukrainian strings fail.

- **PHP, mysqld and mysql for `up` and `down`.** `stand.sh` starts the web servers by `PHP` and MySQL by `MYSQLD`, and stops the MySQL running by `MYSQL`: one of them not found, it stops with code 3; after `up`, `SELECT @@datadir` on 127.0.0.1:33998 has to be the folder `mysql-data` of the stand (`\` or `/` alike), or it stops with code 4. drive.php, addresses.php, yootheme.php, mutants.php and clean-check.php check the same first (`own.inc.php`) and refuse to run on the database of another stand, code 2. In Git Bash: `PHP=/d/OSPanel1/modules/PHP-8.3/php.exe MYSQLD=/d/OSPanel1/modules/MySQL-8.4/bin/mysqld.exe MYSQL=/d/OSPanel1/modules/MySQL-8.4/bin/mysql.exe tests/stand/stand.sh up <stand>`, the same PHP for the checks.
- **One stand at a time.** All stands use MySQL on 127.0.0.1:33998 and the web servers on 127.0.0.1:8097–8102. A check run against one stand while another is up writes into the database of the one that is up. Before a run on another stand: `stand.sh up <that stand>` (it stops the running one first).
- **`live_site` under `php -S`.** The built-in server runs as `cli-server`; Joomla takes it for the command line and makes its base address of the path of the request (`Uri::base()`), so return addresses come out as `index.php/index.php?…`. Not so under Apache or PHP-FPM. `setup` sets `live_site = 'http://127.0.0.1:8097'` in `configuration.php`; a stand made by hand needs the same.
- **SEF.** Left as Joomla installs it: SEF on, URL rewriting off (addresses `/index.php/…`). `php -S` rewrites nothing, so rewriting must stay off; the checks pass with SEF on and with SEF off.
- After installing a package, wait a few seconds before the first request: OPcache of `php -S` looks at changed files every two seconds.
- **Port 2526.** `drive.php` stops its `smtp-sink.php` when it ends. A run that crashes (PHP itself) leaves the sink on 127.0.0.1:2526, still writing into the `mail` folder of its own stand: on the next run, on any stand, every check of the mail would be red. So `drive.php` first checks the port and, if it is busy, stops at once with the message "Port 2526 is busy: an smtp-sink of an earlier run is left, PID …" (exit code 2). Stop that process and run again.
- **Which stands.** While a step is being worked on, and for every release: the whole run on the latest stable Joomla, and `mutants.php` with the names of the mutations of the code changed in this release only (`php tests/stand/mutants.php <stand> <names>`).
- **The older version of Joomla** (the previous minor one) gets the whole run only when the release changes what Joomla reworks between versions: the installer and updates, events, forms and the validation of the options. Otherwise only on a report from a user, and then just what the report is about.
- **All the mutations** only before a major release.
- **Tested with** names only the versions of Joomla on which the whole run has passed.

`php tests/stand/clean-check.php <stand>` on a new stand (nothing of the package installed): install, uninstall keeping the data, install over it, uninstall deleting it; after each uninstallation the files and the tables of the site are compared with a snapshot taken before the installation. `BREAK=file` or `BREAK=table` leaves something behind on purpose: the snapshot checks must turn red. A stand that `drive.php` has used is as good once the package is uninstalled with its data (`keep_data` 0): the first check of `clean-check.php` says whether anything of it is left.

**The order on every stand: `clean-check.php` first, then `drive.php`.** `drive.php` and `addresses.php` leave the package installed, and `clean-check.php` run after them turns red at its first check ("before: nothing of the package") for that reason only.

## By hand

1. Unpack the full package of Joomla (6.1.3 and 6.2.0 from their releases on GitHub, the sha256 checked against the one in the release) into `<stand>/site`, give all the files today's date.
2. `mysqld --no-defaults --initialize-insecure --datadir=<stand>/mysql-data`, then `mysqld --no-defaults --datadir=<stand>/mysql-data --port=33998 --bind-address=127.0.0.1 --mysqlx=OFF`.
3. Database `stand`, user `stand` / `stand-only-pass-1`; install Joomla with `installation/joomla.php` (prefix `st_`, administrator `standadmin` / `stand-only-pass-1`). `error_reporting = maximum`.
   Russian and Ukrainian: copy `language/ru-RU`, `language/uk-UA` and the same of `administrator/language` from a Joomla 6 site that has those languages, without any `*mucronix*` file, then `cli/joomla.php extension:discover` and `extension:discover:install`. Before the package is installed: Joomla installs the languages of an extension only for the languages a site has.
4. Six web servers: `php -S 127.0.0.1:8097 -t <stand>/site` and the same on 8098 to 8102. One has a single worker on Windows, the checks of requests sent at once need several.
5. `php tests/stand/drive.php <stand>`.

**The rule of the mail: a run that may send a message runs only with the mail of the stand caught by `smtp-sink.php`, and the size of the log of `mail()` of PHP (`php_mail.log` of the PHP in use) before and after the run goes into its report.** A stand set up by `stand.sh` sends with `mail()` (Joomla tries a failed message twice, so one message is two lines of that log).

The mail of the stand: `drive.php` points `configuration.php` of the stand at `smtp-sink.php` (127.0.0.1:2526), starts it and stops it at the end, and gives `configuration.php` back byte for byte. `addresses.php` and `yootheme.php` do the same for the time of their runs. Both stop at once when the port is busy. Every message becomes a file in `<stand>/mail`; nothing leaves the machine. It also logs the category `com_mucronixreviews` (`administrator/logs/custom-logging.php`), as an administrator can choose in the Global Configuration. The checks of the email to the moderators are `stage5.inc.php` (`ONLY=5` runs them alone). The checks of the stop words and their exceptions are `stage6.inc.php` (`ONLY=6`); the rules of their options are with the other options in `drive.php`. Both read the mail through `mail.inc.php`. An older version over a newer one is `stage7.inc.php` (`ONLY=7`): a copy of the package with the next number plays the newer version, and its mutations (`downgrade-…`) break the installer script of the older archive, not a file of the site.

`php tests/stand/mutants.php <stand>` breaks one thing at a time in the installed copy (`mutations.php`): the run must stop at a red check that names it. The mutations `downgrade-*` break the installer script of the package in a copy of the archive (stage 7), `edition-*` the line of the edition on the tabs of the options (stage 10: a row of `#__updates` plays an update Joomla has found).

Known harmless mutation: **`rule-groups`** survives, and must. It takes away the refusal of `GroupsRule` for an empty list of groups, but through the options page an empty list never reaches the rule. Checked on the stand of 6.2.2, with and without the mutation, the same result: **Who Can Rate** not sent is refused by Joomla itself before the rule (`required`: "Field required: Who Can Rate"); `['']` and `['0']` become `[0]` in the filter `intarray` and are refused as "Who Can Rate: there is no such group."; an empty string sent as a single value is replaced by Joomla with the default of the field, Registered. The refusal stays in the rule as a guard for a form that might use it without `required`.

YOOtheme Pro: a second clean stand of 6.2.0 the same way, then YOOtheme Pro installed from its archive (`cli/joomla.php extension:install --path=<yootheme_j_5.0.56.zip>`) and made the default template of the site. `php tests/stand/yootheme.php <stand>` installs the package of `build/` and checks the fields, the list of reviews, the element "Mucronix Reviews" and the classes of UIkit; `php tests/stand/mutants.php <stand> --yootheme` breaks one thing at a time for it (`mutations-yootheme.php`).

`plg_content_mxrtest` registers a type of objects for the checks. It is not part of the package.
