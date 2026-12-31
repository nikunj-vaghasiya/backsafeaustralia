<?php
/**
 * disk-alert.php - email an alert when disk usage exceeds a limit.
 *
 * Put the same file in any Magento 2 project, e.g. in pub/disk-alert/. It finds
 * Magento itself and uses that store's own email header, footer, sender and
 * SMTP settings, so nothing needs changing per project.
 * If Magento cannot send, a plain email goes out through PHP mail() instead.
 * Every run is recorded in <magento root>/var/log/disk-alert.log.
 *
 * Usage:
 *   php disk-alert.php           check disks and email if any is over the limit
 *   php disk-alert.php --test    send a test email with current usage, then exit
 *   php disk-alert.php --test --ignore-disabled
 *                                the same, even if the store has "Disable Email
 *                                Communications" on. Only this one email is let
 *                                through; the store's setting is not changed.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

// ---- Settings --------------------------------------------------------------
$threshold   = 40;                              // alert when usage is above this %
$mailTo      = ['test55.23digital@gmail.com'];  // one or more addresses
$sender      = 'general';                       // Magento sender: general, sales, support, custom1, custom2
$storeId     = null;                            // null = default store view, or a store ID
$paths       = [__DIR__];                       // one path per disk
$repeatHours = 6;                               // wait before repeating the same alert
$backupFrom  = '';                              // plain backup sender; blank = the store's own address
$logTimezone = 'Australia/Sydney';              // time zone for the times in the log
// ----------------------------------------------------------------------------

// The nearest folder above this file that contains Magento.
$magentoRoot = __DIR__;
while (!is_file($magentoRoot . '/app/bootstrap.php')) {
    if (dirname($magentoRoot) === $magentoRoot) {
        fwrite(STDERR, "disk-alert: put this file inside a Magento project\n");
        exit(1);
    }
    $magentoRoot = dirname($magentoRoot);
}
$stateFile  = $magentoRoot . '/var/disk-alert.state';
$senderFile = $magentoRoot . '/var/disk-alert.sender';
$logFile    = $magentoRoot . '/var/log/disk-alert.log';

/** Adds a line with the date and time to the log. A log problem never stops an alert. */
function logLine(string $message): void
{
    global $logFile, $logTimezone;

    if (!is_dir(dirname($logFile))) {
        @mkdir(dirname($logFile), 0775, true);
    }
    // At 1 MB (a few months of runs) start a new file and keep one old one.
    if (is_file($logFile) && filesize($logFile) > 1024 ** 2) {
        @rename($logFile, $logFile . '.old');
    }
    $time = (new DateTime('now', new DateTimeZone($logTimezone)))->format('Y-m-d H:i:s T');
    $line = "[$time] " . preg_replace('~\s*[\r\n]+\s*~', ' | ', trim($message)) . "\n";
    if (@file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX) === false) {
        fwrite(STDERR, "disk-alert: cannot write to $logFile\n");
    }
}

function warn(string $message): void
{
    logLine("PROBLEM: $message");
    fwrite(STDERR, "disk-alert: $message\n");
}

function fail(string $message): void
{
    warn($message);
    exit(1);
}

function gb(float $bytes): string
{
    return number_format($bytes / 1024 ** 3, 1) . ' GB';
}

/** Readable size for folders, which range from a few KB to many GB. */
function size(float $bytes): string
{
    if ($bytes >= 1024 ** 3) {
        return number_format($bytes / 1024 ** 3, 2) . ' GB';
    }
    if ($bytes >= 1024 ** 2) {
        return number_format($bytes / 1024 ** 2, 1) . ' MB';
    }
    return number_format($bytes / 1024, 0) . ' KB';
}

/** Space a file or folder takes on disk. Links are not followed. */
function diskUsage(string $path): float
{
    $stat  = @lstat($path);
    $bytes = $stat ? $stat['blocks'] * 512.0 : 0.0;
    if (is_link($path) || !is_dir($path)) {
        return $bytes;
    }
    try {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $path,
                FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_PATHNAME
            ),
            RecursiveIteratorIterator::SELF_FIRST,
            RecursiveIteratorIterator::CATCH_GET_CHILD
        );
        foreach ($items as $item) {
            $stat = @lstat($item);   // false if the file was deleted meanwhile
            $bytes += $stat ? $stat['blocks'] * 512.0 : 0.0;
        }
    } catch (UnexpectedValueException $e) {
        warn("cannot read all of $path");
    }
    return $bytes;
}

/** Magento's top-level folders and their sizes, largest first, then the total. */
function folderSizes(string $root): array
{
    $sizes = [];
    $files = 0.0;
    foreach (@scandir($root) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = "$root/$name";
        if (is_dir($path) && !is_link($path)) {
            $sizes[$name] = diskUsage($path);
        } else {
            $files += diskUsage($path);
        }
    }
    if ($files > 0) {
        $sizes['(files in the main folder)'] = $files;
    }
    arsort($sizes);

    $rows = [];
    foreach ($sizes as $name => $bytes) {
        $rows[] = [(string) $name, size($bytes)];
    }
    if ($rows) {
        $rows[] = ['Total', size(array_sum($sizes))];
    }
    return $rows;
}

/** Escaped text that Gmail and others won't turn into a link (invisible characters around dots). */
function noLink(string $text): string
{
    return str_replace('.', '&#8204;.&#8204;', htmlspecialchars($text));
}

function htmlTable(array $headings, array $rows): string
{
    $style = 'padding:8px 10px;border:1px solid #ddd;text-align:left;';
    $html  = '<table width="100%" style="border-collapse:collapse;margin:15px 0;"><tr>';
    foreach ($headings as $heading) {
        $html .= "<th style=\"$style\">" . htmlspecialchars($heading) . '</th>';
    }
    $html .= '</tr>';
    foreach ($rows as $row) {
        $html .= '<tr>';
        foreach (array_values($row) as $i => $value) {
            $wrap = $i > 0 ? 'white-space:nowrap;' : '';
            $bold = $row[array_key_first($row)] === 'Total' ? 'font-weight:bold;' : '';
            $html .= "<td style=\"$style$wrap$bold\">"
                . ($i === 0 ? noLink($value) : htmlspecialchars($value)) . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</table>';
}

/** How this store sends email, for the --test output. Never includes passwords. */
function mailRoute($om, $config, int $storeId): string
{
    $routes = [];
    if ($config->getValue('system/smtp/transport', 'store', $storeId) === 'smtp') {
        $routes[] = 'Magento SMTP ' . $config->getValue('system/smtp/host', 'store', $storeId)
            . ':' . $config->getValue('system/smtp/port', 'store', $storeId);
    }
    foreach ($om->get(\Magento\Framework\Module\ModuleListInterface::class)->getNames() as $module) {
        if (stripos($module, 'smtp') !== false) {
            $routes[] = "SMTP extension $module";
        }
    }
    return $routes ? implode(', ', $routes) : "the server's own mailer (no SMTP found in Magento)";
}

/**
 * Makes "Disable Email Communications" read as "No" inside this process only.
 * Wraps config reading, so nothing is written to the database or shared cache.
 */
function ignoreDisabledSetting($config): void
{
    $property = new ReflectionProperty(\Magento\Framework\App\Config::class, 'types');
    $property->setAccessible(true);
    $types = $property->getValue($config);
    $types['system'] = new class ($types['system']) implements \Magento\Framework\App\Config\ConfigTypeInterface {
        private $real;

        public function __construct($real)
        {
            $this->real = $real;
        }

        public function get($path = '')
        {
            return substr((string) $path, -20) === '/system/smtp/disable' ? '0' : $this->real->get($path);
        }

        public function clean()
        {
            $this->real->clean();
        }
    };
    $property->setValue($config, $types);
}

/** Send through Magento with the store's header, footer, sender and SMTP. Returns the mail route. */
function sendWithMagento(
    string $root,
    array $to,
    string $sender,
    ?int $storeId,
    string $subject,
    string $intro,
    array $disks,
    array $folders,
    string $senderFile,
    bool $ignoreDisabled
): string {
    require_once $root . '/app/bootstrap.php';

    // custom_entry_point keeps this script's file name out of the links in the email.
    $params = ['custom_entry_point' => true] + $_SERVER;
    $om = \Magento\Framework\App\Bootstrap::create(BP, $params)->getObjectManager();
    $om->get(\Magento\Framework\App\State::class)->setAreaCode('frontend');
    $om->configure(
        $om->get(\Magento\Framework\App\ObjectManager\ConfigLoader::class)->load('frontend')
    );

    $stores = $om->get(\Magento\Store\Model\StoreManagerInterface::class);
    $storeId = $storeId ?? (int) $stores->getDefaultStoreView()->getId();
    $stores->setCurrentStore($storeId);

    $config = $om->get(\Magento\Framework\App\Config\ScopeConfigInterface::class);
    $from = (string) $config->getValue("trans_email/ident_$sender/email", 'store', $storeId);
    if ($from !== '') {
        // Remembered so the backup email has a sender even when Magento is down.
        @file_put_contents($senderFile, $from);
    }

    if ($ignoreDisabled) {
        ignoreDisabledSetting($config);
    }
    if ($config->isSetFlag('system/smtp/disable', 'store', $storeId)) {
        throw new RuntimeException('email sending is disabled in Magento '
            . '(Stores > Configuration > Advanced > System > Mail Sending Settings)');
    }

    $timezone = $config->getValue('general/locale/timezone', 'store', $storeId) ?: 'UTC';
    $checked  = (new DateTime('now', new DateTimeZone($timezone)))->format('j M Y, g:i a T');

    $html = '{{template config_path="design/email/header_template"}}'
        . '<p><strong>{{var heading|raw}}</strong></p>'
        . '<p>{{var intro}}</p>'
        . '{{var tables|raw}}'
        . '<p>Checked: {{var checked}}</p>'
        . '{{template config_path="design/email/footer_template"}}';

    $tables = htmlTable(['Location', 'Used', 'Free', 'Total'], $disks);
    if ($folders) {
        $tables .= '<p><strong>Magento folders, largest first</strong></p>'
            . htmlTable(['Folder', 'Size'], $folders);
    }

    $email = $om->create(\Magento\Email\Model\Template::class);
    $email->setTemplateType(\Magento\Framework\App\TemplateTypesInterface::TYPE_HTML);
    $email->setTemplateText($html);

    // Lets Magento's mail builder use the HTML above without a registered template.
    $template = new class ($email, $subject) implements \Magento\Framework\Mail\TemplateInterface {
        private $email;
        private $subject;
        private $vars = [];

        public function __construct($email, string $subject)
        {
            $this->email = $email;
            $this->subject = $subject;
        }

        public function processTemplate()
        {
            $this->email->setUseAbsoluteLinks(true);
            return $this->email->getProcessedTemplate($this->vars);
        }

        public function getSubject()
        {
            return $this->subject;
        }

        public function setVars(array $vars)
        {
            $this->vars = $vars;
            return $this;
        }

        public function setOptions(array $options)
        {
            $this->email->setDesignConfig($options);
            return $this;
        }

        public function isPlain()
        {
            return false;
        }

        public function getType()
        {
            return \Magento\Framework\App\TemplateTypesInterface::TYPE_HTML;
        }
    };

    $factory = new class ($template) implements \Magento\Framework\Mail\Template\FactoryInterface {
        private $template;

        public function __construct($template)
        {
            $this->template = $template;
        }

        public function get($identifier, $namespace = null)
        {
            return $this->template;
        }
    };

    $builder = $om->create(
        \Magento\Framework\Mail\Template\TransportBuilder::class,
        ['templateFactory' => $factory]
    );
    $builder->setTemplateIdentifier('disk_alert')
        ->setTemplateOptions(['area' => 'frontend', 'store' => $storeId])
        ->setTemplateVars([
            'heading' => noLink($subject),
            'intro'   => $intro,
            'tables'  => $tables,
            'checked' => $checked,
        ])
        ->setFromByScope($sender, $storeId);
    foreach ($to as $address) {
        $builder->addTo($address);
    }
    $builder->getTransport()->sendMessage();

    return "from $from through " . mailRoute($om, $config, $storeId);
}

/** Plain backup email, so an alert still goes out if Magento is broken. */
function sendPlain(array $to, string $from, string $subject, string $body): bool
{
    $headers = ['Content-Type' => 'text/plain; charset=UTF-8'];
    if ($from !== '') {
        $headers['From'] = $from;
    }
    return mail(implode(', ', $to), $subject, $body, $headers, $from !== '' ? "-f$from" : '');
}

$host   = gethostname() ?: 'unknown host';
$isTest = in_array('--test', $argv, true);
$ignoreDisabled = in_array('--ignore-disabled', $argv, true);
if ($ignoreDisabled && !$isTest) {
    fail('--ignore-disabled only works together with --test');
}
$all    = [];
$over   = [];
$errors = 0;

foreach ($paths as $path) {
    $total = @disk_total_space($path);
    $free  = @disk_free_space($path);
    if (!$total || $free === false) {
        warn("cannot read disk usage for $path");
        $errors++;
        continue;
    }
    $percent = ($total - $free) / $total * 100;
    $all[$path] = [
        'path'  => $path,
        'used'  => sprintf('%.1f%%', $percent),
        'free'  => gb($free),
        'total' => gb($total),
    ];
    if ($percent > $threshold) {
        $over[$path] = $all[$path];
    }
}
if (!$all) {
    fail('no disks could be checked');
}

$current = implode("\n", array_keys($over));

$usage = [];
foreach ($all as $disk) {
    $usage[] = "{$disk['used']} used, {$disk['free']} free of {$disk['total']}";
}
$usage = ($isTest ? 'TEST run: ' : 'Checked: ') . implode('; ', $usage);

if (!$isTest) {
    // Everything is under the limit: forget past alerts so the next one sends at once.
    if (!$over) {
        if (is_file($stateFile)) {
            unlink($stateFile);
        }
        logLine("$usage. Under the $threshold% limit, no email needed.");
        exit($errors ? 1 : 0);
    }
    // Same disks already reported recently: stay quiet.
    if (is_file($stateFile)
        && file_get_contents($stateFile) === $current
        && time() - filemtime($stateFile) < $repeatHours * 3600
    ) {
        logLine("$usage. OVER the $threshold% limit, no email: already sent within the last $repeatHours hours.");
        exit($errors ? 1 : 0);
    }
}

$disks   = $isTest ? $all : $over;
$subject = $isTest ? "[TEST] Disk alert on $host" : "[ALERT] Disk usage above $threshold% on $host";
$intro   = $isTest
    ? "This is a test email. Alerts are sent when disk usage goes above $threshold%."
    : "Disk usage has gone above the $threshold% limit. Please free up some space or increase the storage.";

logLine($isTest ? "$usage. Sending a test email..." : "$usage. OVER the $threshold% limit, sending an email...");

// Reads every file in Magento, so it only runs when an email is going out.
$folders = folderSizes($magentoRoot);

try {
    $route = sendWithMagento(
        $magentoRoot, $mailTo, $sender, $storeId, $subject, $intro, $disks, $folders, $senderFile,
        $ignoreDisabled
    );
    $sentBy = "Magento, with the store header and footer\nSent $route";
} catch (Throwable $e) {
    warn('Magento could not send: ' . $e->getMessage());
    $lines = '';
    foreach ($disks as $disk) {
        $lines .= "{$disk['path']}: {$disk['used']} used ({$disk['free']} free of {$disk['total']})\n";
    }
    if ($folders) {
        $lines .= "\nMagento folders, largest first:\n";
        foreach ($folders as [$name, $size]) {
            $lines .= "$name: $size\n";
        }
    }
    if ($backupFrom === '' && is_file($senderFile)) {
        $saved = trim((string) file_get_contents($senderFile));
        $backupFrom = filter_var($saved, FILTER_VALIDATE_EMAIL) ? $saved : '';
    }
    if (!sendPlain($mailTo, $backupFrom, $subject, "$intro\n\n$lines")) {
        fail('the plain backup email failed too');
    }
    $sentBy = 'PHP mail(), as a plain backup email';
}

logLine(($isTest ? 'TEST EMAIL SENT' : 'ALERT EMAIL SENT') . ' to ' . implode(', ', $mailTo) . " by $sentBy");

if ($isTest) {
    echo 'Test email for ' . implode(', ', $mailTo) . " handed over by $sentBy\n";
    exit(0);
}

// Recorded only after a successful send, so a failed email is retried next run.
if (@file_put_contents($stateFile, $current) === false) {
    fail("cannot write $stateFile, so alerts will repeat on every run");
}
exit($errors ? 1 : 0);