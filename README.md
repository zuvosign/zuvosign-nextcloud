# ZuvoSign: send for signature and check signatures from your files

![Free unlimited eSign with ZuvoSign](https://raw.githubusercontent.com/zuvosign/zuvosign-nextcloud/main/assets/free-unlimited-esign.png)

A Nextcloud app. Send a PDF for signature and check signed PDFs from the file menu of your own server.

- **Send for signature**: choose a PDF, type who signs (up to 5 people), send. Each person gets an email with a
  signature box and a date on the last page. When everyone has signed, the signed copy is saved next to the original.
- **Check signatures**: choose a signed PDF or `.p7m` file to see whether it is signed, by whom, and whether it changed
  after signing. The file is not kept by ZuvoSign.
- **Each person their own account**: everyone adds their own ZuvoSign API key in their personal settings, so nobody
  sees another person's documents. Admins choose which groups may use the app.

You need a ZuvoSign account and an API key (made in ZuvoSign under Developers, with the read, files, write and
send permissions). This app is free and open source (AGPL-3.0-or-later). It is a connector only: the signing service
itself runs at ZuvoSign.

## What leaves your server

Only when someone chooses Send or Check: the chosen file, the title and message they type and the names and email
addresses of the people who sign go to `api.zuvosign.com`. Every 15 minutes a background job asks ZuvoSign about
requests that are still waiting, to save the signed copy. If your server has a public https address, ZuvoSign also
tells it when a request is done (a signed webhook to `/apps/zuvosign/webhook/<token>`).

## Build

```sh
npm ci
node build.mjs             # words, l10n/ and js/
node build.mjs --release   # release/zuvosign-<version>.tar.gz
php tests/run.php          # the rules, without a server
```

Server versions: 33, 34 and 35. PHP 8.2 or newer.

## Security

See [SECURITY.md](SECURITY.md).
