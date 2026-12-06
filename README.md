# authres_status plugin for roundcube

This plugin checks the Authentication-Results headers that were added by your MTA and displays an icon to show the verification status. Parsing of the Authentication-Results headers is more or less done according to [RFC8601](https://www.rfc-editor.org/rfc/rfc8601) which supports DKIM, DomainKeys, SPF, Sender-ID and SMTP AUTH result values.

This plugin is partially based on [dkimstatus](https://github.com/jvehent/dkimstatus) by jvehent, which was based on a plugin by [Vladimir Mach](http://www.wladik.net).

Icons by [brankic1979](http://brankic1979.com/icons);

## Install
If not using composer, copy all files to your plugins/ folder and add 'authres_status' to your $config['plugins'] array in config/main.inc.php or config/config.inc.php.

### Your mta
The plugin only shows the results that your mta added, it doesn't verify anything itself. The internal DKIM verifier has been removed in v0.8, it verified the message while reading it and could be fooled.

Postfix alone doesn't check DKIM or DMARC, so use a milter that checks both, eg rspamd or opendkim with opendmarc. Without DMARC results a mail with a forged From domain and no signature is only shown as no signature.

## Configuration
If you want to show the status icon next to the sender in your message list, enable this in your settings. With the Elastic skin there is no separate status column, the icon is shown before the sender. You can also choose which statuses you would like to see/ignore.

### Trusted mta's (since v0.3)
An email can be passed through many mta's before it finally ends up in your mailbox. Each mta can add additional headers to the email, thus also Authentication-Result headers. This makes it possible for a malicious mta to add a Authentication-Result header that has a passing result, eventhough the signature is invalid (or not existing). Section [2.2](https://www.rfc-editor.org/rfc/rfc8601#section-2.2) of RFC8601 states that every Authentication-Result headers should start with an authserv-id. Often the authserv-id is equal to the fqdn of the mta.

Since version 0.3 you can add a comma separated list of authserv-id's that you trust, then only results from those mta's will be displayed. If you are not sure what the authserv-id from your mta is, toggle the 'raw message headers' display in the preview pane and look for a **Authentication-Results** header. It should look like:
```
Authentication-Results: example.com;
                  sender-id=hardfail header.from=example.com;
                  dkim=pass (good signature) header.i=sender@example.com
```

The text between `Authentication-Results:` and the first `;` is the authserv-id, in the example above it is `example.com`.

Without trusted mta's only headers with the same authserv-id as the newest header are used, as the newest header is added by your own mta (if the newest header has no authserv-id, eg postfix can add those for smtp auth, see #25, only headers without an authserv-id are used). With trusted mta's only headers that start with one of your authserv-id's are used, an authserv-id like `@example.com` trusts `example.com` and all its subdomains (eg when you have more than one mx). So make sure your mta adds an authserv-id and removes Authentication-Results headers with that authserv-id from incoming mail (see [section 5](https://www.rfc-editor.org/rfc/rfc8601#section-5) of RFC8601), then set it here.

### Multiple From addresses
A From header can contain more than one address ([RFC5322 section 3.6.2](https://www.rfc-editor.org/rfc/rfc5322#section-3.6.2)). Mail clients don't send this, but it can be used to show a spoofed second author next to a valid signature of the first one. So when the addresses have different domains, the status is never a pass.

## Translations

Similar to the roundcube project itself this plugin uses Transifex for translations. Please make any translation changes here: https://app.transifex.com/roundcube/roundcube-webmail/plugin-authres_status/

## Tested
Requires Roundcube 1.6 or higher and PHP 8.1 or higher, tested on 1.6 and 1.7
