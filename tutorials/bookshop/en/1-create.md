# Create the application

One command writes an application that already answers over HTTP and in the terminal. You create it, call it both ways, and find the few lines that make it work.

## Install the command line

You need PHP 8.4 or newer with the `mbstring`, `dom` and `pdo_sqlite` extensions, and Composer 2. The commands are for a POSIX shell: Linux, macOS or WSL.

```bash
composer global require kariricode/cli
kcli doctor
```

`kcli doctor` checks the machine before you create anything. Each line should say `OK`.

If the shell does not find `kcli`, add the directory that `composer global config bin-dir --absolute` prints to your `PATH`.

## Create the application

```bash
kcli new bookshop --install
cd bookshop
```

```text output
…
✓ Application: …/bookshop

  cd bookshop
  kcli serve
```

With `--install`, Composer runs before the directory is published, so a download that fails leaves nothing half done. This is what you will work with:

| Path | What it holds |
|---|---|
| `src/Flow/Subscribe/` | The first flow: its input, its rule and its two edges |
| `config/routes.php` | The HTTP routes |
| `config/commands.php` | The console commands |
| `config/container.php` | The settings and the services |
| `tests/` | The tests, which already pass |

## Call it over HTTP

Start the server and leave it running. PHP reads the files again on each request, so the changes of the next chapters show up without a restart.

```bash server
kcli serve
```

In another terminal, inside `bookshop`, subscribe someone. Send spaces and capitals on purpose:

```bash
curl -i http://127.0.0.1:8000/subscriptions \
  -H 'Content-Type: application/json' \
  -d '{"email": "  MARIA@Example.com ", "name": "  maria silva "}'
```

```http output
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"email":"maria@example.com","name":"Maria Silva"}
```

The address came back trimmed and in lower case, and the name with its capitals. No controller did that. In `src/Flow/Subscribe/SubscribeInput.php`, each field of the input says how it is cleaned and what it has to be:

```php look=src/Flow/Subscribe/SubscribeInput.php
public function __construct(
    #[Validate('required', 'email')]
    #[Sanitize('trim', 'lower_case')]
    public string $email,
    #[Validate('required', ['length', ['max' => 255]])]
    #[Sanitize('trim', 'capitalize')]
    public string $name,
) {}
```

## Call it in the terminal

The same application answers in the console:

```bash
php bin/console subscribe '  MARIA@Example.com ' '  maria silva '
```

```json output
{"email":"maria@example.com","name":"Maria Silva"}
```

The two calls ran the same **flow**. A flow cleans the input, checks it, and only then runs your rule. HTTP and the console are its edges: they read the input and write the answer, and hold no rule.

```text
HTTP     POST /subscriptions ┐                             ┌ 200 and JSON, or 422 and each error
                             ├ clean ─ check ─ your rule ──┤
Console  subscribe           ┘                             └ JSON and exit 0, or each error and exit 65
```

## Send something wrong

```bash
curl -i http://127.0.0.1:8000/subscriptions \
  -H 'Content-Type: application/json' \
  -d '{"email": "maria", "name": ""}'
```

```http output
HTTP/1.1 422 Unprocessable Content
Content-Type: application/problem+json

{
  "type": "about:blank",
  "title": "Unprocessable Content",
  "status": 422,
  "detail": "The request content is invalid.",
  "errors": [
    {"detail": "The email must be a valid email address.", "pointer": "#/email", "code": "string.email"},
    {"detail": "The name field is required.", "pointer": "#/name", "code": "logic.required"}
  ]
}
```

Both errors came at once, each with a pointer to its field, so a form can show them in place. The format is [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457), and every refusal of the application uses it.

## Run the tests

```bash
composer test
```

```text output
…
OK (13 tests, 45 assertions)
```

## What you have

An application with one flow, two edges and its tests. The rule of `Subscribe` only gives the input back. In the next chapter you write one that decides something.

This application, as the command line writes it, is also in [01-first-app](../../../01-first-app).
