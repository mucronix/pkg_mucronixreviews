<?php

/**
 * The mail of the stand: smtp-sink.php, which drive.php starts, writes every message as a file in <stand>/mail.
 * Included by stage5.inc.php, stage6.inc.php, stage11.inc.php and stage12.inc.php.
 */

/** Sets something in configuration.php of the stand */
function config(array $values): void
{
    global $site;

    $conf = file_get_contents("$site/configuration.php");

    foreach ($values as $name => $value) {
        $conf = preg_replace('~public \$' . $name . ' = .*?;~', 'public $' . $name . ' = ' . var_export($value, true) . ';', $conf);
    }

    file_put_contents("$site/configuration.php", $conf);
    sleep(3);
}

/** The messages the stand has sent since the last clear: to, subject, plain text */
function mailbox(): array
{
    global $stand;

    $files = glob("$stand/mail/*.eml") ?: [];
    usort($files, fn ($a, $b) => (int) basename($a) <=> (int) basename($b));
    $mails = [];

    foreach ($files as $file) {
        $raw = str_replace("\r\n", "\n", (string) file_get_contents($file));
        [$head, $body] = explode("\n\n", $raw, 2) + ['', ''];
        $head = preg_replace("~\n[ \t]+~", ' ', $head);

        // The plain part of a message with parts
        if (preg_match('~boundary="?([^";\n]+)~i', $head, $m)) {
            foreach (explode('--' . $m[1], $body) as $part) {
                if (stripos($part, 'text/plain') !== false) {
                    [$partHead, $body] = explode("\n\n", ltrim($part, "\n"), 2) + ['', ''];
                    $head .= "\n" . $partHead;
                    break;
                }
            }
        }

        if (preg_match('~^Content-Transfer-Encoding:\s*quoted-printable~mi', $head)) {
            $body = quoted_printable_decode($body);
        } elseif (preg_match('~^Content-Transfer-Encoding:\s*base64~mi', $head)) {
            $body = base64_decode($body);
        }

        preg_match('~^To:\s*(.*)$~mi', $head, $to);
        preg_match('~^Subject:\s*(.*)$~mi', $head, $subject);
        preg_match_all('~[\w.+-]+@[\w.-]+~', $to[1] ?? '', $addresses);

        $mails[] = ['to' => array_map('strtolower', $addresses[0]), 'subject' => mb_decode_mimeheader(trim($subject[1] ?? '')), 'body' => trim($body)];
    }

    return $mails;
}

function clearMail(): void
{
    global $stand;

    array_map('unlink', glob("$stand/mail/*.eml") ?: []);
}

/** Who got the messages, each address once, sorted */
function mailedTo(array $mails): array
{
    $to = array_unique(array_merge(...array_column($mails, 'to') ?: [[]]));
    sort($to);

    return $to;
}
