# Setting up a new site

*Rev 7.4 (30 Dec 2026)*

If you are to have a secure site, purchase and install an SSL certificate. This will permit the use of the https scheme.   If you want users who attempt to access the site using http to be automatically switched to https. Find the .htaccess file in the public_html directory.   Edit this file and find the line RewriteEngine on.  Immediately after that line, add the following three lines.

    RewriteCond %{HTTPS} off
    RewriteCond %{HTTP_HOST} ^(www.)?nlpdebug.org
    RewriteRule ^(.*)$ https://www.nlpdebug.org/$1 [R,L]

Install the latest version of Drupal 11 using Composer.  Using Composer for the core provides the ability to use it for the many available modules.  Several of which are used by NLP Services and require Composer.

First, install a TTY console on your local system such as PuTTY.  Access your account on your hosting server and get the TTY login: Username and Password. Then login into the user using PuTTY and the login credentials.  Some hosting services provide a terminal app with cPanel.  Using that is
typically easier.

Then install Composer on your site.

    mkdir myStateName
    cd myStateName

    echo 'alias composer="php -d allow\_url\_fopen=On ${HOME}/composer.phar"' >> ~/.bashrc
    source ~/.bashrc
    cd ~
    curl -k -O https://getcomposer.org/installer
    php -d allow\_url\_fopen=On installer
    composer -V
    composer self-update

## Setting up the database

Before installing the Drupal core, set up a database for your site.   Follow the instructions for creating the database from the Drupal website.  This process will create a database name and specify or create a username and password.  Save these. For example:

    Database name:  mysite_drup002
    Username:       dbadmin
    Password:       something secure

## Prepare to install the core Drupal:

Use your TTY app to redefine the public HTML directory (In the commands below, change Oregon to your state):

    mv ~/public_html ~/public_html_backup
    ln -s ~/myStateName/web/ ~/public_html

Create a directory for the private files for saving API keys.  Every NLP site uses `private-files` in the account's home directory, next to `myStateName` and outside the web tree, so nothing in it can be downloaded over the web:

    mkdir -p ~/private-files/keys
    chmod 750 ~/private-files ~/private-files/keys

On a cPanel host, the website runs as your own account, so no other permissions are needed.  On a server where the website runs as a different user (such as `www-data` on Ubuntu), give that user's group access too: `sudo chgrp -R www-data ~/private-files`.

## Install Drupal
Then use composer to get the core:

    The directory for myStateName was created above.  Be sure 
    to be in the parent directory for myStateName when running composer.

    composer create-project drupal/recommended-project:^11 myStateName

Once the composer has finished, go to your site's main page: mysite.sfx, e.g., oregonnlp.org.

There you will complete the installation of Drupal.   You will need the information about the email for the administrator and the Drupal database.

## Control who can create an account

From the admin menu, select Configuration.  In the PEOPLE section, select Account settings.  In the "Registration and cancellation" section, use the "Who can register accounts" to select "Administrators only".  This removes the option to request a new account on the user login block.  And, it removes the most common way that trolls attempt to get access to the site.

Drupal has to be told where the private-files directory is, by setting `file_private_path` in the site's `settings.php` file.  Drupal creates that file during the installation above.  It must be done before installing NLP Services, which won't install without it.  Drupal makes `settings.php` read-only during installation, so make it writable, append the setting, and make it read-only again:

    chmod u+w ~/myStateName/web/sites/default/settings.php
    echo "\$settings['file_private_path'] = '$HOME/private-files';" >> ~/myStateName/web/sites/default/settings.php
    chmod 444 ~/myStateName/web/sites/default/settings.php

The setting must be the full path, starting with `/`, such as `$settings['file_private_path'] = '/home/sandbox6/private-files';`.  PHP does not understand `~`, so `'~/private-files'` will not work.  The shell fills in `$HOME` with your home directory's full path, while the `\` before `$settings` keeps the shell from treating that one as a variable.  If `settings.php` is owned by another user (such as `www-data`), the commands need `sudo`.  Putting `sudo` in front of `echo` is not enough, because the `>>` still runs as you, so use `tee` instead:

    sudo chmod u+w ~/myStateName/web/sites/default/settings.php
    echo "\$settings['file_private_path'] = '$HOME/private-files';" | sudo tee -a ~/myStateName/web/sites/default/settings.php
    sudo chmod 444 ~/myStateName/web/sites/default/settings.php

Check the result with:

    tail -n 2 ~/myStateName/web/sites/default/settings.php

Then clear all caches (Configuration > Performance > Clear all caches, or `drush cr`). Drupal only registers the `private://` file system when it rebuilds its caches, so until then API keys can't be saved even though the setting is in place.

## Require the support modules

*Only when NLP Services is not installed with composer.  If it is (see "Install NLP Services with composer" below), skip this step: composer installs all of these along with NLP Services.*

This version of NLP Services requires six additional modules: "Automated Logout" (autologout), "Encrypt" (encrypt), "Key" (key), "Real AES" (real_aes), "SMTP Authentication Support" (smtp) and "Token" (token).  It also uses the mPDF and PDF Parser libraries and the Bartik theme.  These should all be installed using composer.

    composer require 'drupal/autologout:^2.0'
    composer install
    composer require mpdf/mpdf
    composer require smalot/pdfparser
    composer require 'drupal/bartik:^1.1'
    composer require 'drupal/token:^1.18'
    composer require 'drupal/smtp:^1.4'
    composer require 'drupal/real_aes:^2.6'
    composer require 'drupal/key:^1.23'
    composer require 'drupal/encrypt:^3.3'

## Install drush

    composer require drush/drush

## Install NLP Services with composer

NLP Services can be installed with composer straight from its GitHub repository.  Composer then also installs the support modules, the mPDF library and the Bartik theme, so the composer commands under "Require the support modules" above are not needed.

First tell composer where to find NLP Services.  Edit the `composer.json` file in the site's root directory (`myStateName/composer.json`, the one created by `composer create-project`) and add the NLP Services repository to the `repositories` section, keeping the Drupal entry that is already there:

    "repositories": [
        {
            "type": "composer",
            "url": "https://packages.drupal.org/8"
        },
        {
            "type": "vcs",
            "url": "https://github.com/DemocraticPartyofOregon/NLP_Services"
        }
    ],

Or let composer make the same change:

    cd myStateName
    composer config repositories.nlpservices vcs https://github.com/DemocraticPartyofOregon/NLP_Services

Then install NLP Services from the branch for this version:

    composer require 'drupal/nlpservices:dev-NLP_Services_V7_4'

Composer puts the module in `web/modules/custom/nlpservices`, using the `installer-paths` entry for `type:drupal-custom-module` that `drupal/recommended-project` already has in `composer.json`.  Later changes on the branch are picked up with these commands, run from the `myStateName` directory:

    composer update drupal/nlpservices
    vendor/bin/drush updb
    vendor/bin/drush cr

`drush updb` applies any changes the new code makes to the database (it says "No pending updates" when there are none), and `drush cr` makes Drupal notice new pages, services and libraries.  Once the drush alias below is set up, plain `drush updb` and `drush cr` work too.

### A few things to check:

- The command-line PHP must have the imap extension, or composer will refuse to install NLP Services.
- If the module was already uploaded to `web/modules/custom/nlpservices`, rename or remove that directory before running `composer require`.
- A `composer update` replaces any files uploaded by FTP since, so use one method or the other for each site.

### Moving an existing site to a newer version

A site installed from an earlier branch (for example `dev-NLP_Services_V7_3`) keeps following that branch until it is switched.  To move it to this version, run from the `myStateName` directory:

    composer require 'drupal/nlpservices:dev-NLP_Services_V7_4'
    vendor/bin/drush updb
    vendor/bin/drush cr

Back up the database first: `drush updb` changes it, and the earlier version can't use it afterwards.

## Install and enable nlpservices module

Use the Extend icon on the left sidebar to install the NLP Services module.  Drupal will not enable it until the support modules above have been downloaded, and it enables the six required modules along with it.

Use the Appearance icon to select the Bartik theme.

## FTP deploy account permissions

If ongoing deployments will use a dedicated FTP account rather than the SSH/install account, that FTP account needs write access into the tree the site was installed under, not just into new files. (PhpStorm's Deployment feature, as used for ORDems' own live sites, is one example of such deployments.) The Drupal install itself (composer, git, drush) is normally run over SSH as your own login (e.g., `nlpadmin`). That leaves every file owned by that user. A separate FTP-only account created later for automated uploads (e.g., via vsftpd) is a different Linux user. Unless explicitly granted access, it can only create new files inside directories it has write permission on. It cannot overwrite files it doesn't own or share a group with. This is easy to miss because the very first full-tree deployment succeeds, since it's all new files. Only a later deployment that re-uploads an existing file fails, with something like `553 Could not create file`.

To avoid this, when the FTP account is created, add it to the group that owns the installed site files and make that tree group-writable:

    sudo usermod -aG nlpadmin ftpuser
    sudo chmod -R g+w /home/myStateName/myStateName

Replace `nlpadmin` and `ftpuser` with the actual install user and FTP user for the site. The FTP client (PhpStorm) needs a fresh login after this to pick up the new group membership.


## Configure the support modules

The SMTP module must be configured to permit the nlpservices module to send emails.   You will have to get the SMTP information from the email vendor. To use the SMTP module you will have to set an email account.  This account is for sending emails and can be named <notifications@nlpservices.org>.  The email name is configurable and includes the actual name of the site, i.e. <notifications@mysite.com>. Your vendor hosting the site will provide an adequate service, and you should use it. When you create the email account, you will need to get the following from your vendor:

    SMTP server -  typically mail.mysite.sfx or smtp.mysite.sfx
    SMTP port - typically 25
    email address - <notifications@mtsite.sfx>
    password - to log into the email account.
    E-mail from address - The same as the email you created.

The use of the site's email and the setup will help ensure delivery of emails. This helps avoid spam filters.

Configure the autologout module to inhibit auto logout for the administrator and the NLP Admin.

Configure the editor so the NLP Admin and the NLP Coordinator have the "Full HTML" option available.  This is needed to permit the use of the "nlpservices" text format for the content that is used in the emails sent to the NLs.  Also, add additional buttons to the toolbar for the "Full HTML" format.  The buttons to add are: "Insert image", "Insert link", and "Remove link".  This will allow the use of images and links in the emails sent to the NLs.

## Install the NLP Services module

With the required modules installed, NLP Services should install.

## Add the NLP logo to the Drupal main menu

Go to Configuration->User Interface->Navigation Settings.  Choose Custom logo and upload drupal_menu_logo.png.  It can be found at modules/custom/nlpservices/img/drupal_menu_logo.png.

## Set up the cron job in cPanel

NLP Services does its background work on Drupal cron: processing MiniVAN and matchback emails, forwarding notification replies, and the turf and activist code checks.  Each run does about 3 minutes of work, so cron must run every 15 minutes from a cron job on the server.  Drupal's automated cron runs only when someone visits a page and is not enough.  Set up the cron job before enabling any of the cron tasks.

In cPanel, open Cron Jobs (in the Advanced section).  Under "Add New Cron Job", set "Common Settings" to "Once Per Fifteen Minutes (*/15 * * * *)".  In the Command box, enter the following on one line:

    cd /home/myAccount/myStateName && /usr/local/bin/php vendor/drush/drush/drush.php --quiet --uri=https://www.mysite.org cron

Replace `myAccount` with the cPanel account name, `myStateName` with the directory the site was installed in (the one holding `vendor` and `web`), and `https://www.mysite.org` with the site's address.  Then click Add New Cron Job.

Notes on the command:

- Use `/usr/local/bin/php`.  It is the host's PHP selector and picks the PHP version set for the account.  Calling a PHP version directly, such as `/opt/alt/php83/usr/bin/php`, fails from cron.
- Use `vendor/drush/drush/drush.php`.  `vendor/bin/drush` and `vendor/drush/drush/drush` are shell scripts, so PHP prints them instead of running cron.
- `--uri` is needed, or Drupal builds links in emails with `http://default`.
- `--quiet` keeps cron from emailing the output of every run.  To see errors while testing, leave it off and set the Cron Email at the top of the Cron Jobs page.

Once the cron job runs, turn off automated cron: from the Admin menu, select Configuration, then Cron in the SYSTEM section, set "Run cron every" to Never and click Save configuration.

To check the cron job, wait 15 minutes and open the Enable Cron tasks page from the NLP configuration menu.  It shows when the cron job last ran, or a caution if no run has been seen in the last hour.

## Add a drush alias for the SSH shell

On cPanel hosts, running `drush` at the SSH prompt prints a page of `sh: error importing function definition` lines before its real output.  These come from helper functions (`which`, `module`, `scl`) that the cPanel login shell exports and that drush's subshell can't read.  They are harmless, but running drush through PHP directly, the same way the cron job does, avoids them.  To make that the default, add an alias to the account's `~/.bashrc`:

    echo "alias drush='/usr/local/bin/php /home/myAccount/myStateName/vendor/drush/drush/drush.php'" >> ~/.bashrc
    source ~/.bashrc

Replace `myAccount` and `myStateName` as in the cron command.  After this, `drush cr`, `drush uli`, and so on work quietly from any directory and always act on this site.

- If the alias isn't there after logging in again, the account's `~/.bash_profile` doesn't read `~/.bashrc`.  Add the same line to `~/.bash_profile` instead.
- The alias only applies at the SSH prompt.  Cron jobs and scripts don't see it, so they still need the full command.

## Configuring Drupal Theme

NLP Services was developed and tested with the Bartik theme.  There should be no specific dependency on theme but the Bartik standard options produce pleasing NLP displays.  The default block structure for Bartik may not be exactly what is needed for NLP Services.   From the menu bar, click Structure->Block layout.  Move, Disable, or Place Blocks to configure the theme as follows:

      Header
        Page title
        Site branding
      Primary Menu
        Main navigation   - Configure to remove the title
      Secondary menu
        User account menu   - Configure to remove the title
      Highlighted
        Primary admin actions
        Status Messages
        Primary tabs
        Secondary tabs
      Content
        Main page content

All other regions are empty.  You can add content to regions for custom purposes for your use of the site.

The NLP Services pages all assume they have the full width to display information.  If the site has any blocks on either the right or left sidebars, suppress display of these sidebar blocks.  From the Admin menu, navigate to Structure, Block layout, find the sidebar blocks that are active.  Click on configure for each and set the "Show block on specific pages" to except and enter nlp*.

From the menu bar, click Configuration and then click the Site Information link.   In Site Details set the Site name to NLP Services and the E-mail address to <notifications@mysite.sfx>.

### Configure the Logo and the Favicon

From the menu bar, click Appearance, select Bartik as the default theme and then click Settings for the Bartik theme. Remove the selection for the default logo and use the one provided by NLP Services.  It can be found at modules/custom/nlpservices/img/nlp_logo.png.  Then unselect the favicon option and use this one: modules/custom/nlpservices/img/nlp_favicon.ico.  Then click Save configuration.

The two files are found in the NLP Services module.

    modules/custom/nlpservices/img/nlp_logo.png
    modules/custom/nlpservices/img/nlp_favicon.ico

## Get the keys for the walk sheet map

Each walk sheet PDF includes a map of the turf with a pin at each door.  Making the map takes two steps, each with its own service:

- **Geocoding** finds where each door is.  **Geocodio** places most pins on the building itself and needs an API key.  Without a Geocodio key, NLP Services uses the free **US Census geocoder**, which needs no key but places the pins along the street in front of the houses.  Even with Geocodio, any door Geocodio isn't sure about is double-checked with Census.
- **Mapbox** draws the map image (the same map service VoteBuilder uses).  It needs an access token.  **Without a Mapbox token, walk sheets have no map**; everything else works as before.

Both keys are stored with the Key module in the private files directory set up above, so `file_private_path` must be working first.

### Mapbox access token

1. Sign up at <https://account.mapbox.com/auth/signup/>.  Mapbox asks for a credit card even for the free tier.
2. On the account page (<https://account.mapbox.com/>), under **Access tokens**, copy the **Default public token**.  It starts with `pk.`.  You can instead click **Create a token** to make one just for this site (e.g., named for the state); the default public scopes are all it needs.
3. Don't add **URL restrictions** to the token.  The site asks Mapbox for the map from the server, not from a browser, so a URL-restricted token is refused.

The free tier covers 50,000 maps a month.  Each turf's map is made once and kept until the turf's addresses change, so printing a walk sheet again doesn't count against it.

### Geocodio API key (optional, recommended)

1. Sign up at <https://dash.geocod.io/register>.
2. In the dashboard, open **API Keys** and create a key, named for the site (e.g., `oregonnlp.org`).  Copy it; it's a long string of letters and digits.

The free plan covers 2,500 lookups a day.  Each door counts as one lookup, but only when its turf's map is first made (or remade after its addresses change), so a day of new turfs averaging 50 doors uses about 2,500 lookups for 50 turfs.  Sites that share one Geocodio account share the daily limit, so give each site its own account if several will be busy at once.  If the limit is reached (or Geocodio is down), maps are made with Census alone, and each is made again with Geocodio the next time its walk sheet is printed.

### Enter the keys

On the NLP configuration page, click **Step 3: Set up the map keys for the walk sheets**.  Paste the Mapbox token and the Geocodio key, click **Save**, then click **Test the stored keys**.  Each key should report that it works.  (The Geocodio test uses one lookup.)

The page shows only the first and last few characters of each stored key.  To change a key, paste the new one and save; leaving a box blank keeps the stored key.  Check **Remove** to delete a key: without Geocodio, maps use Census alone; without Mapbox, walk sheets have no map.

## Configure NLP Services

Navigate to the Manage Committee menu item.  Look for the link for downloading documents.  Click that and download the NlpConfiguration document and finish setting up NLP Services.
