#!/usr/bin/env php
<?php
/**
 * Pin Zero Code Guardian
 * Zero-dependency static analysis tool for architecture, style, and security.
 * Under GPL License.
 */

declare(strict_types=1);

// Terminal colors
define('COLOR_RED', "\033[0;31m");
define('COLOR_GREEN', "\033[0;32m");
define('COLOR_YELLOW', "\033[0;33m");
define('COLOR_BLUE', "\033[0;34m");
define('COLOR_CYAN', "\033[0;36m");
define('COLOR_BOLD', "\033[1m");
define('COLOR_RESET', "\033[0m");

class CodeGuardian {
    private string $projectDir;
    private array $violations = [];
    private int $filesScanned = 0;
    
    // Severity mapping
    private array $rules = [
        'naming' => 'ERROR',
        'no-html-in-controller' => 'WARNING',
        'no-db-in-view' => 'ERROR',
        'no-raw-pdo' => 'ERROR',
        'sql-injection' => 'ERROR',
        'command-injection' => 'ERROR',
        'xss-escaping' => 'WARNING',
        'insecure-config' => 'WARNING',
        'weak-crypto' => 'WARNING',
        'unsafe-deserialization' => 'ERROR',
        'ssrf' => 'WARNING',
        'superglobals' => 'WARNING',
    ];

    public function __construct(string $projectDir) {
        $this->projectDir = rtrim($projectDir, DIRECTORY_SEPARATOR);
    }

    public function run(array $cliArgs = []): int {
        $files = [];

        if (!empty($cliArgs)) {
            foreach ($cliArgs as $arg) {
                $path = realpath($arg);
                if (!$path) {
                    $path = realpath($this->projectDir . DIRECTORY_SEPARATOR . $arg);
                }

                if ($path && is_file($path)) {
                    $files[] = $path;
                } elseif ($path && is_dir($path)) {
                    $files = array_merge($files, $this->findFiles($path));
                } else {
                    echo COLOR_RED . "Warning: File or directory not found: $arg" . COLOR_RESET . "\n";
                }
            }
        } else {
            // Default behavior: scan all
            $files = $this->findFiles($this->projectDir . DIRECTORY_SEPARATOR . 'pin');
            $rootFiles = ['index.php', 'load.php'];
            foreach ($rootFiles as $rf) {
                $path = $this->projectDir . DIRECTORY_SEPARATOR . $rf;
                if (file_exists($path)) {
                    $files[] = $path;
                }
            }
        }

        $files = array_unique($files);
        foreach ($files as $file) {
            $ext = pathinfo($file, PATHINFO_EXTENSION);
            if ($ext === 'php' || $ext === 'phtml') {
                $this->analyzeFile($file);
            }
        }

        return $this->printReport();
    }

    private function findFiles(string $dir): array {
        $files = [];
        if (!is_dir($dir)) return $files;
        
        $it = new RecursiveDirectoryIterator($dir);
        $display = new RecursiveIteratorIterator($it);
        foreach ($display as $file) {
            if ($file->isFile()) {
                $files[] = $file->getPathname();
            }
        }
        return $files;
    }

    private function addViolation(string $file, int $line, string $rule, string $message): void {
        $severity = $this->rules[$rule] ?? 'WARNING';
        $this->violations[$file][] = [
            'line' => $line,
            'rule' => $rule,
            'severity' => $severity,
            'message' => $message
        ];
    }

    private function analyzeFile(string $file): void {
        $this->filesScanned++;
        $content = @file_get_contents($file);
        if ($content === false) return;
        
        $tokens = token_get_all($content);
        $relativePath = str_replace($this->projectDir . DIRECTORY_SEPARATOR, '', $file);
        
        // Unified directory separation for rule checks
        $normalizedPath = str_replace('\\', '/', $relativePath);
        
        // Parse comments for ignore annotations
        list($fileIgnores, $lineIgnores) = $this->parseIgnoreComments($tokens);

        // Rule Check: Naming Conventions for Page Classes
        if (strpos($normalizedPath, 'pin/pages/') === 0) {
            $this->checkNamingConvention($normalizedPath, $tokens, $fileIgnores);
        }

        $this->analyzeTokens($normalizedPath, $tokens, $fileIgnores, $lineIgnores);

        // Rule Check: settings.php safety parameters
        if ($normalizedPath === 'pin/config/settings.php') {
            $this->checkSettingsSafety($normalizedPath, $tokens, $fileIgnores);
        }
    }

    private function parseIgnoreComments(array $tokens): array {
        $fileIgnores = [];
        $lineIgnores = [];
        
        foreach ($tokens as $token) {
            if (is_array($token) && ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT)) {
                $text = $token[1];
                $line = $token[2];
                
                // Match @guardian-disable <rule>
                if (preg_match('/@guardian-disable(?:-file)?\s+([a-zA-Z0-9\-_\s,]+)/', $text, $matches)) {
                    $parts = explode(',', $matches[1]);
                    foreach ($parts as $p) {
                        $fileIgnores[trim($p)] = true;
                    }
                }
                // Match @guardian-disable-next-line <rule>
                if (preg_match('/@guardian-disable-next-line\s+([a-zA-Z0-9\-_\s,]+)/', $text, $matches)) {
                    $parts = explode(',', $matches[1]);
                    foreach ($parts as $p) {
                        $lineIgnores[$line + 1][trim($p)] = true;
                        $lineIgnores[$line + 2][trim($p)] = true; // Buffer for spacing
                    }
                }
            }
        }
        return [$fileIgnores, $lineIgnores];
    }

    private function isIgnored(array $fileIgnores, array $lineIgnores, int $line, string $rule): bool {
        if (isset($fileIgnores[$rule]) || isset($fileIgnores['all'])) return true;
        if (isset($lineIgnores[$line][$rule]) || isset($lineIgnores[$line]['all'])) return true;
        return false;
    }

    private function analyzeTokens(string $normalizedPath, array $tokens, array $fileIgnores, array $lineIgnores): void {
        $isView = (strpos($normalizedPath, 'pin/views/') === 0 || strpos($normalizedPath, 'pin/partials/') === 0);
        $isPage = (strpos($normalizedPath, 'pin/pages/') === 0);
        $isDbLib = ($normalizedPath === 'pin/libs/db.php');
        $tokenCount = count($tokens);

        for ($i = 0; $i < $tokenCount; $i++) {
            $token = $tokens[$i];
            if (!is_array($token)) {
                continue;
            }

            $id = $token[0];
            $text = $token[1];
            $line = $token[2];

            if ($this->isIgnored($fileIgnores, $lineIgnores, $line, 'all')) {
                continue;
            }

            $ctx = [
                'path' => $normalizedPath,
                'line' => $line,
                'id' => $id,
                'text' => $text,
                'tokens' => $tokens,
                'index' => $i,
                'fileIgnores' => $fileIgnores,
                'lineIgnores' => $lineIgnores,
                'isView' => $isView,
                'isPage' => $isPage,
                'isDbLib' => $isDbLib
            ];

            $this->runAllChecks($ctx);
        }
    }

    private function runAllChecks(array $ctx): void {
        $this->checkDbInView($ctx);
        $this->checkHtmlInController($ctx);
        $this->checkRawPdo($ctx);
        $this->checkSuperglobals($ctx);
        $this->checkWeakCrypto($ctx);
        $this->checkUnsafeDeserialization($ctx);
        $this->checkSqlInjectionRule($ctx);
        $this->checkCommandInjectionRule($ctx);
        $this->checkSsrfRule($ctx);
        $this->checkXssEscapingRule($ctx);
    }

    private function checkDbInView(array $ctx): void {
        if ($ctx['isView'] && !$this->isIgnored($ctx['fileIgnores'], $ctx['lineIgnores'], $ctx['line'], 'no-db-in-view')) {
            if ($ctx['id'] === T_STRING && preg_match('/^db_/', $ctx['text'])) {
                $this->addViolation($ctx['path'], $ctx['line'], 'no-db-in-view', "Database operations are not allowed in views. Found call to '{$ctx['text']}()'.");
            }
        }
    }

    private function checkHtmlInController(array $ctx): void {
        if ($ctx['isPage'] && !$this->isIgnored($ctx['fileIgnores'], $ctx['lineIgnores'], $ctx['line'], 'no-html-in-controller')) {
            if ($ctx['id'] === T_ECHO || $ctx['id'] === T_PRINT || ($ctx['id'] === T_STRING && strtolower($ctx['text']) === 'printf')) {
                $this->addViolation($ctx['path'], $ctx['line'], 'no-html-in-controller', "Controllers should not output directly. Found '{$ctx['text']}'. Use load_view() instead.");
            }
        }
    }

    private function checkRawPdo(array $ctx): void {
        if (!$ctx['isDbLib'] && !$this->isIgnored($ctx['fileIgnores'], $ctx['lineIgnores'], $ctx['line'], 'no-raw-pdo')) {
            if ($ctx['id'] === T_NEW) {
                $next = $this->getNextNonWhitespace($ctx['tokens'], $ctx['index']);
                if ($next && $next[0] === T_STRING && strtolower($next[1]) === 'pdo') {
                    $this->addViolation($ctx['path'], $ctx['line'], 'no-raw-pdo', "Direct PDO instantiations are not allowed outside db.php. Use db_* wrappers.");
                }
            }
        }
    }

    private function checkSuperglobals(array $ctx): void {
        if (!$this->isIgnored($ctx['fileIgnores'], $ctx['lineIgnores'], $ctx['line'], 'superglobals') && $ctx['id'] === T_VARIABLE) {
            if (in_array($ctx['text'], ['$_GET', '$_POST', '$_REQUEST', '$_SESSION'])) {
                if ($ctx['path'] !== 'index.php' && $ctx['path'] !== 'load.php' && strpos($ctx['path'], 'pin/libs/') !== 0) {
                    $this->addViolation($ctx['path'], $ctx['line'], 'superglobals', "Avoid direct usage of superglobal '{$ctx['text']}'. Use request_post(), request_query() or session_get() wrappers.");
                }
            }
        }
    }

    private function checkWeakCrypto(array $ctx): void {
        if (!$this->isIgnored($ctx['fileIgnores'], $ctx['lineIgnores'], $ctx['line'], 'weak-crypto') && $ctx['id'] === T_STRING) {
            if (in_array(strtolower($ctx['text']), ['md5', 'sha1'])) {
                $next = $this->getNextNonWhitespace($ctx['tokens'], $ctx['index']);
                if ($next === '(') {
                    $this->addViolation($ctx['path'], $ctx['line'], 'weak-crypto', "Use of weak cryptographic function '{$ctx['text']}()'. Use password_hash() instead.");
                }
            }
        }
    }

    private function checkUnsafeDeserialization(array $ctx): void {
        if (!$this->isIgnored($ctx['fileIgnores'], $ctx['lineIgnores'], $ctx['line'], 'unsafe-deserialization')) {
            if ($ctx['id'] === T_STRING && strtolower($ctx['text']) === 'unserialize') {
                $next = $this->getNextNonWhitespace($ctx['tokens'], $ctx['index']);
                if ($next === '(') {
                    $this->addViolation($ctx['path'], $ctx['line'], 'unsafe-deserialization', "Unsafe deserialization detected with 'unserialize()'. Use json_decode() instead.");
                }
            }
        }
    }

    private function checkSqlInjectionRule(array $ctx): void {
        if (!$this->isIgnored($ctx['fileIgnores'], $ctx['lineIgnores'], $ctx['line'], 'sql-injection')) {
            if ($ctx['id'] === T_STRING && preg_match('/^(db_find_all|db_find_first|db_get_scalar|db_exec|db_query)$/', $ctx['text'])) {
                $next = $this->getNextNonWhitespace($ctx['tokens'], $ctx['index']);
                if ($next === '(') {
                    $this->checkSqlInjection($ctx['path'], $ctx['line'], $ctx['text'], $ctx['tokens'], $ctx['index']);
                }
            }
        }
    }

    private function checkCommandInjectionRule(array $ctx): void {
        if (!$this->isIgnored($ctx['fileIgnores'], $ctx['lineIgnores'], $ctx['line'], 'command-injection')) {
            if ($ctx['id'] === T_STRING && preg_match('/^(exec|shell_exec|system|passthru|popen|proc_open)$/', $ctx['text'])) {
                $next = $this->getNextNonWhitespace($ctx['tokens'], $ctx['index']);
                if ($next === '(') {
                    $this->checkCommandInjection($ctx['path'], $ctx['line'], $ctx['text'], $ctx['tokens'], $ctx['index']);
                }
            }
        }
    }

    private function checkSsrfRule(array $ctx): void {
        if (!$this->isIgnored($ctx['fileIgnores'], $ctx['lineIgnores'], $ctx['line'], 'ssrf')) {
            if ($ctx['id'] === T_STRING && preg_match('/^(curl_exec|file_get_contents|fsockopen|pfsockopen)$/', $ctx['text'])) {
                $next = $this->getNextNonWhitespace($ctx['tokens'], $ctx['index']);
                if ($next === '(') {
                    $this->checkSsrf($ctx['path'], $ctx['line'], $ctx['text'], $ctx['tokens'], $ctx['index']);
                }
            }
        }
    }

    private function checkXssEscapingRule(array $ctx): void {
        if ($ctx['isView'] && !$this->isIgnored($ctx['fileIgnores'], $ctx['lineIgnores'], $ctx['line'], 'xss-escaping')) {
            if ($ctx['id'] === T_OPEN_TAG_WITH_ECHO || $ctx['id'] === T_ECHO) {
                $this->checkXssEscaping($ctx['path'], $ctx['line'], $ctx['tokens'], $ctx['index']);
            }
        }
    }

    private function checkNamingConvention(string $relativePath, array $tokens, array $fileIgnores): void {
        if (isset($fileIgnores['naming'])) return;
        
        $filename = basename($relativePath);
        if ($filename === 'index.php') return;

        // Verify file is snake_case
        $nameWithoutExt = pathinfo($filename, PATHINFO_FILENAME);
        if (!preg_match('/^[a-z0-9_]+$/', $nameWithoutExt)) {
            $this->addViolation($relativePath, 1, 'naming', "Filename '$filename' must be in snake_case.php format.");
        }

        // Expected class name: e.g. user_profile -> UserProfilePage
        $parts = explode('_', $nameWithoutExt);
        $pascalCase = '';
        foreach ($parts as $part) {
            $pascalCase .= ucfirst($part);
        }
        $expectedClass = $pascalCase . 'Page';

        // Find defined classes
        $classes = [];
        $tokenCount = count($tokens);
        for ($i = 0; $i < $tokenCount; $i++) {
            if (is_array($tokens[$i]) && $tokens[$i][0] === T_CLASS) {
                $next = $this->getNextNonWhitespace($tokens, $i);
                if ($next && $next[0] === T_STRING) {
                    $classes[] = $next[1];
                }
            }
        }

        if (empty($classes)) {
            $this->addViolation($relativePath, 1, 'naming', "No class definition found in page file. Expected class '$expectedClass'.");
        } else {
            $foundExpected = false;
            foreach ($classes as $class) {
                if ($class === $expectedClass) {
                    $foundExpected = true;
                    break;
                }
            }
            if (!$foundExpected) {
                $this->addViolation($relativePath, 1, 'naming', "Class '" . implode(', ', $classes) . "' does not match file name convention. Expected class '$expectedClass'.");
            }
        }
    }

    private function checkSqlInjection(string $relativePath, int $line, string $funcName, array $tokens, int $funcIndex): void {
        $argsTokens = $this->getFunctionFirstArgumentTokens($tokens, $funcIndex);
        
        $hasConcatenation = false;
        $hasVariable = false;
        $hasInterpolation = false;

        foreach ($argsTokens as $tok) {
            if (is_array($tok)) {
                $id = $tok[0];
                if ($id === T_VARIABLE) {
                    $hasVariable = true;
                }
                if ($id === T_ENCAPSED_AND_WHITESPACE || $id === T_DOUBLE_COLON) {
                    $hasInterpolation = true;
                }
            } else {
                if ($tok === '.') {
                    $hasConcatenation = true;
                }
            }
        }

        if ($hasInterpolation || ($hasConcatenation && $hasVariable)) {
            $this->addViolation($relativePath, $line, 'sql-injection', "Potential SQL Injection in '$funcName()'. Use prepared parameters rather than variable concatenation/interpolation.");
        }
    }

    private function checkCommandInjection(string $relativePath, int $line, string $funcName, array $tokens, int $funcIndex): void {
        $argsTokens = $this->getFunctionFirstArgumentTokens($tokens, $funcIndex);
        
        $hasVariable = false;
        $hasConcatenation = false;
        $hasInterpolation = false;

        foreach ($argsTokens as $tok) {
            if (is_array($tok)) {
                if ($tok[0] === T_VARIABLE) {
                    $hasVariable = true;
                }
                if ($tok[0] === T_ENCAPSED_AND_WHITESPACE) {
                    $hasInterpolation = true;
                }
            } else {
                if ($tok === '.') {
                    $hasConcatenation = true;
                }
            }
        }

        if ($hasVariable || $hasInterpolation || $hasConcatenation) {
            $this->addViolation($relativePath, $line, 'command-injection', "Command Injection risk in '$funcName()'. Safely escape variables with escapeshellarg() or escapeshellcmd().");
        }
    }

    private function checkSsrf(string $relativePath, int $line, string $funcName, array $tokens, int $funcIndex): void {
        $argsTokens = $this->getFunctionFirstArgumentTokens($tokens, $funcIndex);
        
        $hasVariable = false;
        $hasConcatenation = false;
        $hasInterpolation = false;

        foreach ($argsTokens as $tok) {
            if (is_array($tok)) {
                if ($tok[0] === T_VARIABLE) {
                    $hasVariable = true;
                }
                if ($tok[0] === T_ENCAPSED_AND_WHITESPACE) {
                    $hasInterpolation = true;
                }
            } else {
                if ($tok === '.') {
                    $hasConcatenation = true;
                }
            }
        }

        if ($hasVariable || $hasInterpolation || $hasConcatenation) {
            $this->addViolation($relativePath, $line, 'ssrf', "Potential SSRF/unvalidated resource read in '$funcName()'. Restrict and validate inputs.");
        }
    }

    private function checkXssEscaping(string $relativePath, int $line, array $tokens, int $index): void {
        $exprTokens = [];
        $tokenCount = count($tokens);

        for ($j = $index + 1; $j < $tokenCount; $j++) {
            $tok = $tokens[$j];
            if (is_string($tok)) {
                if ($tok === ';') break;
                $exprTokens[] = $tok;
            } else {
                $id = $tok[0];
                if ($id === T_CLOSE_TAG) break;
                $exprTokens[] = $tok;
            }
        }

        $hasVariable = false;
        foreach ($exprTokens as $tok) {
            if (is_array($tok) && $tok[0] === T_VARIABLE) {
                $hasVariable = true;
                break;
            }
        }

        if (!$hasVariable) return;

        // Parse first non-whitespace token inside expression
        $firstToken = null;
        $secondToken = null;
        foreach ($exprTokens as $tok) {
            if (is_array($tok) && $tok[0] === T_WHITESPACE) continue;
            if ($firstToken === null) {
                $firstToken = $tok;
            } elseif ($secondToken === null) {
                $secondToken = $tok;
                break;
            }
        }

        $isSafe = false;
        if (is_array($firstToken) && $firstToken[0] === T_STRING) {
            $funcName = strtolower($firstToken[1]);
            // Known safe rendering helpers
            $safeHelpers = ['h', 'url', 'asset', 'load_partial', 'load_view', 'form_open', 'input_tag', 'submit_tag', 'label_tag', 'select_tag'];
            if (in_array($funcName, $safeHelpers) && $secondToken === '(') {
                $isSafe = true;
            }
        }

        if (!$isSafe) {
            $this->addViolation(str_replace('\\', '/', $relativePath), $line, 'xss-escaping', "Unescaped dynamic output in view. Wrap variables in h() to prevent XSS.");
        }
    }

    private function checkSettingsSafety(string $relativePath, array $tokens, array $fileIgnores): void {
        if (isset($fileIgnores['insecure-config'])) return;

        $tokenCount = count($tokens);
        for ($i = 0; $i < $tokenCount; $i++) {
            if (is_array($tokens[$i]) && $tokens[$i][0] === T_STRING && $tokens[$i][1] === 'define') {
                $next = $this->getNextNonWhitespace($tokens, $i);
                if ($next === '(') {
                    $args = $this->getFunctionArguments($tokens, $i);
                    if (count($args) >= 2) {
                        $arg1 = $args[0];
                        $arg2 = $args[1];
                        
                        $isAllowSetup = false;
                        if (count($arg1) === 1 && is_array($arg1[0]) && $arg1[0][0] === T_CONSTANT_ENCAPSED_STRING) {
                            $val = trim($arg1[0][1], "'\"");
                            if ($val === 'ALLOW_SETUP') {
                                $isAllowSetup = true;
                            }
                        }

                        if ($isAllowSetup) {
                            $isTrue = false;
                            if (count($arg2) === 1 && is_array($arg2[0]) && $arg2[0][0] === T_STRING && strtolower($arg2[0][1]) === 'true') {
                                $isTrue = true;
                            }
                            if ($isTrue) {
                                $this->addViolation($relativePath, $tokens[$i][2], 'insecure-config', "ALLOW_SETUP is enabled ('true'). Disable this in production.");
                            }
                        }
                    }
                }
            }

            if (is_array($tokens[$i]) && $tokens[$i][0] === T_STRING && $tokens[$i][1] === 'ini_set') {
                $next = $this->getNextNonWhitespace($tokens, $i);
                if ($next === '(') {
                    $args = $this->getFunctionArguments($tokens, $i);
                    if (count($args) >= 2) {
                        $arg1 = $args[0];
                        $arg2 = $args[1];
                        
                        $isDisplayErrors = false;
                        if (count($arg1) === 1 && is_array($arg1[0]) && $arg1[0][0] === T_CONSTANT_ENCAPSED_STRING) {
                            $val = trim($arg1[0][1], "'\"");
                            if ($val === 'display_errors') {
                                $isDisplayErrors = true;
                            }
                        }

                        if ($isDisplayErrors) {
                            $val2 = '';
                            if (count($arg2) === 1 && is_array($arg2[0])) {
                                if ($arg2[0][0] === T_CONSTANT_ENCAPSED_STRING) {
                                    $val2 = strtolower(trim($arg2[0][1], "'\""));
                                } elseif ($arg2[0][0] === T_STRING) {
                                    $val2 = strtolower($arg2[0][1]);
                                }
                            }
                            if (in_array($val2, ['on', '1', 'true'])) {
                                $this->addViolation($relativePath, $tokens[$i][2], 'insecure-config', "display_errors is enabled ('$val2'). Disable in production.");
                            }
                        }
                    }
                }
            }
        }
    }

    private function getNextNonWhitespace(array $tokens, int $index): mixed {
        $count = count($tokens);
        for ($j = $index + 1; $j < $count; $j++) {
            $tok = $tokens[$j];
            if (is_array($tok) && $tok[0] === T_WHITESPACE) continue;
            return $tok;
        }
        return null;
    }

    private function getFunctionFirstArgumentTokens(array $tokens, int $index): array {
        $argsTokens = [];
        $count = count($tokens);

        $openParenIndex = -1;
        for ($j = $index + 1; $j < $count; $j++) {
            if ($tokens[$j] === '(') {
                $openParenIndex = $j;
                break;
            }
        }

        if ($openParenIndex === -1) return [];

        $parenDepth = 1;
        for ($j = $openParenIndex + 1; $j < $count; $j++) {
            $tok = $tokens[$j];
            if ($tok === '(') {
                $parenDepth++;
            } elseif ($tok === ')') {
                $parenDepth--;
                if ($parenDepth === 0) break;
            } elseif ($tok === ',' && $parenDepth === 1) {
                break;
            }

            if (is_array($tok) && $tok[0] === T_WHITESPACE) continue;
            $argsTokens[] = $tok;
        }

        return $argsTokens;
    }

    private function getFunctionArguments(array $tokens, int $index): array {
        $arguments = [];
        $count = count($tokens);

        $openParenIndex = -1;
        for ($j = $index + 1; $j < $count; $j++) {
            if ($tokens[$j] === '(') {
                $openParenIndex = $j;
                break;
            }
        }

        if ($openParenIndex === -1) return [];

        $currentArg = [];
        $parenDepth = 1;
        for ($j = $openParenIndex + 1; $j < $count; $j++) {
            $tok = $tokens[$j];
            if ($tok === '(') {
                $parenDepth++;
                $currentArg[] = $tok;
            } elseif ($tok === ')') {
                $parenDepth--;
                if ($parenDepth === 0) {
                    if (!empty($currentArg)) {
                        $arguments[] = $currentArg;
                    }
                    break;
                }
                $currentArg[] = $tok;
            } elseif ($tok === ',' && $parenDepth === 1) {
                $arguments[] = $currentArg;
                $currentArg = [];
            } else {
                if (is_array($tok) && $tok[0] === T_WHITESPACE) continue;
                $currentArg[] = $tok;
            }
        }

        return $arguments;
    }

    private function printReport(): int {
        echo COLOR_BOLD . "\n=============================================\n";
        echo "           PIN ZERO CODE GUARDIAN            \n";
        echo "=============================================\n" . COLOR_RESET;
        
        $errorCount = 0;
        $warningCount = 0;

        foreach ($this->violations as $file => $violations) {
            echo "\n" . COLOR_BOLD . COLOR_BLUE . "📄 File: $file" . COLOR_RESET . "\n";
            foreach ($violations as $v) {
                $sevColor = COLOR_YELLOW;
                if ($v['severity'] === 'ERROR') {
                    $sevColor = COLOR_RED;
                    $errorCount++;
                } else {
                    $warningCount++;
                }

                echo sprintf(
                    "  [%s] Line %d: %s (%s)\n",
                    $sevColor . $v['severity'] . COLOR_RESET,
                    $v['line'],
                    $v['message'],
                    COLOR_CYAN . $v['rule'] . COLOR_RESET
                );
            }
        }

        echo COLOR_BOLD . "\n---------------------------------------------\n";
        echo "Resumen del Análisis:\n";
        echo "  Archivos Escaneados: {$this->filesScanned}\n";
        
        if ($errorCount > 0) {
            echo "  Errores Críticos: " . COLOR_RED . $errorCount . COLOR_RESET . "\n";
        } else {
            echo "  Errores Críticos: " . COLOR_GREEN . "0" . COLOR_RESET . "\n";
        }

        if ($warningCount > 0) {
            echo "  Advertencias: " . COLOR_YELLOW . $warningCount . COLOR_RESET . "\n";
        } else {
            echo "  Advertencias: " . COLOR_GREEN . "0" . COLOR_RESET . "\n";
        }
        
        echo "---------------------------------------------\n" . COLOR_RESET;

        if ($errorCount > 0) {
            echo COLOR_RED . COLOR_BOLD . "❌ GUARDIAN REJECTED: El código contiene errores de arquitectura o seguridad.\n\n" . COLOR_RESET;
            return 1;
        } else {
            echo COLOR_GREEN . COLOR_BOLD . "✅ GUARDIAN APPROVED: Código limpio y seguro.\n\n" . COLOR_RESET;
            return 0;
        }
    }
}

// Execute CLI
$dir = dirname(__FILE__);
$guardian = new CodeGuardian($dir);
$args = array_slice($argv, 1);
$exitCode = $guardian->run($args);
exit($exitCode);
