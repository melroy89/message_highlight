# Message Highlights

Colour-code messages in Roundcube’s message list so important mail is easier to spot.

![Roundcube inbox with fictional messages highlighted by sender and subject](screenshots/social-preview.png)

## Features

Create and manage rules in **Settings → Message Highlights**.

- Highlight messages by **From**, **To**, **Cc**, or **Subject** using case-insensitive text matching.
- Match an **exact email address or domain** in From, To, and Cc. Domain matches apply to the specified domain only.
- Highlight **unread messages** automatically. When a message is marked read, the next matching rule applies or the row returns to its normal style.
- **Reorder rules** to control which colour wins when several rules match.
- Switch between a **subtle coloured left edge** and a **full-row background highlight** in Elastic. Full-row highlights automatically adjust the text colour for contrast.

![Message Highlights rule editor in Roundcube Elastic, showing unread, sender, subject, recipient and Cc rules](screenshots/rule-editor.png)

## Install

Run Composer from the Roundcube installation directory.

```sh
composer require melroy89/message_highlight:dev-master
```

If Composer asks whether to activate the plugin, answer **N**. Then add `message_highlight` to the existing plugin list in `config/config.inc.php`.

```php
$config['plugins'] = [
    // Existing plugins…
    'message_highlight',
];
```

Administrators can define default rules in the plugin’s configuration file. See [config.inc.php-dist](./config.inc.php-dist) for examples.

## Support and credits

Report bugs or request features through [GitHub Issues](https://github.com/melroy89/message_highlight/issues).

Melroy van den Berg maintains this plugin, building on earlier work by Gene Hawkins and [original author Cor Bosman](https://github.com/corbosman/message_highlight).

## License

Licensed under the [GNU General Public License, version 2](./LICENSE).
