# Tutorials

| Tutorial | What you end with |
|---|---|
| [Build a bookshop](bookshop/en/README.md), or [in Portuguese](bookshop/pt-br/README.md) | Seven chapters, from an empty folder to a release: [06-bookshop](../06-bookshop) |

Every command, file and output of a tutorial is followed in [CI](../.github/workflows/tutorials.yml) with the
packages that a reader installs that day.

## Follow one with a program

[follow.mjs](follow.mjs) does what a reader does: it runs the commands, writes the files and compares what it
sees with the text. It stops at the first difference.

```bash
node tutorials/follow.mjs bookshop --into=/tmp/shop
```

It needs Node.js 20 or newer, PHP and Composer, and takes one or two minutes. Composer installs `kcli` and `kcode`,
so the directory of `composer global config bin-dir --absolute` has to be in the `PATH`.

## Change one

1. Edit the chapter in `en/` and follow it. `--until=4` leaves the application as chapter 4 does, and `--from=5`
   goes on from there, with `--into` naming the application.
2. Make the same change in `pt-br/`. What a reader types and sees is the same in both languages, and
   `node tutorials/test.mjs` says where it is not.
3. When the application changed, put the new one in [06-bookshop](../06-bookshop) and keep its README.
   `--compare=06-bookshop` names each file that differs.

## What a block says

GitHub shows a fenced block and hides the words after its language. Here they say what a reader does with it:

| Block | Meaning |
|---|---|
| `bash` | Commands to run in the application. `exit=65` when they end with that code |
| `bash server` | A command that keeps running in another terminal |
| `text output`, `json output`, `http output` | What the commands above print. An HTTP answer shows its status, the headers that matter and the whole body |
| `json log` | Fields of a line in the terminal of the server |
| `php file=src/A.php` | A file to create, or with `replace` one to write again |
| `diff file=src/A.php` | An edit: lines to find, to remove (`-`) and to add (`+`). `@@` starts another place |
| `php look=src/A.php` | An excerpt of a file that is already there |

`…` stands for the part of an output that is not shown. A block with no word after its language is an
illustration, and nobody checks it.
