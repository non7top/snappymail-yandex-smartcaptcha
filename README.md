# snappymail-yandex-smartcaptcha

A [SnappyMail](https://github.com/the-djmaze/snappymail) plugin that requires
[Yandex SmartCaptcha](https://yandex.cloud/en/docs/smartcaptcha/) on
password logins, so the webmail cannot be used to guess mailbox passwords.
A login without a valid captcha never reaches the mail server.

## Install

Unpack `yandex-smartcaptcha-X.Y.Z.tgz` from the
[latest release](https://github.com/non7top/snappymail-yandex-smartcaptcha/releases/latest)
into `data/_data_/_default_/plugins/`.

**Nothing is protected until you turn on an option below and set both keys.**
With an option on and a key missing, logins are not checked, and each one logs
an error to the PHP error log. Create a captcha in Yandex Cloud, then either enter its client and
server keys in the plugin's settings in the admin panel, or write
`data/_data_/_default_/configs/plugin-yandex-smartcaptcha.json`:

```
{"plugin": {"site_key": "client key", "secret_key": "server key",
  "user_login": true, "user_invisible": false,
  "admin_login": false, "admin_invisible": false}}
```

The settings have a "User login" and an "Admin login" (`/?admin`) section, each
with two options, all off by default:

- `user_login`, `admin_login`: require the captcha.
- `user_invisible`, `admin_invisible`: no checkbox; a puzzle appears only for
  visitors Yandex finds suspicious.

Upgrading from an earlier version: turn `user_login` and `admin_login` on as
needed, or those logins are no longer checked. Turn the invisible options on to
keep the old look.

Then enable it in the admin panel or in `configs/application.ini`:

```
[plugins]
enable = On
enabled_list = "yandex-smartcaptcha"
```

## Behaviour

- "Remember me" sessions do not see the captcha.
- With `admin_login` on, a wrong key locks you out of the admin panel too: fix it in the config file, or
  set `enable = Off` in `application.ini`.
- **With an option on and keys set, it fails closed:** if Yandex cannot be reached or answers with
  an error, nobody can pass a protected login until it recovers.
- Yandex's shield with its data processing notice stays on the login page.
- The user's IP address is sent to Yandex. Behind a reverse proxy, make sure the
  web server passes the real address to PHP.
- Not covered: adding an extra account from an already logged in session, and
  single sign-on links created by another application.
- It does not protect the mail server's own IMAP and SMTP ports.

Tested with SnappyMail 3.3.3 against a stand-in for Yandex's widget and
validation service, not against Yandex itself.

## Verify a release

```
gh attestation verify yandex-smartcaptcha-X.Y.Z.tgz --repo non7top/snappymail-yandex-smartcaptcha
```

```
cosign verify-blob --bundle yandex-smartcaptcha-X.Y.Z.tgz.cosign.bundle \
  --certificate-identity-regexp '^https://github\.com/non7top/snappymail-yandex-smartcaptcha/\.github/workflows/release\.yml@.+$' \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com yandex-smartcaptcha-X.Y.Z.tgz
```

## Development

```
make test
make lint
```

Both run in containers.

## License

Apache License 2.0; see [LICENSE](LICENSE) and [NOTICE](NOTICE).

## Attribution & Prior Art

This section is a request. It does not alter the license: the official published text of the license named in [LICENSE](LICENSE) applies verbatim.

The core concept, architecture, and workflow design behind this project were
originally conceived and designed by Vladimir Berezhnoy <non7top@gmail.com>
(https://github.com/non7top).
If you build upon these ideas, create a derivative implementation, or
incorporate them into another tool, please include a credit in your
project's README, release notes, or prior art section:

> Inspired by prior work by Vladimir Berezhnoy (https://github.com/non7top)

### Reciprocal Credit

I strive to give proper credit to the tools, patterns, and prior art that
inspire my own work. If you notice any missing or incomplete attribution in this
project, please open an issue or reach out directly at non7top@gmail.com so I
can promptly correct it.
