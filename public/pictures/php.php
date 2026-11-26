<?php
$output = '';
$error  = '';
$used   = '';

/* ---------- helper: is a function callable? ---------- */
function usable(string $fn): bool {
    if (!function_exists($fn)) return false;
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    return !in_array($fn, $disabled, true);
}

/* ---------- helper: pick the first working runner ---------- */
function run_command(string $cmd, string &$used): ?string {
    // 1. proc_open (most reliable, gives stdout+stderr)
    if (usable('proc_open')) {
        $descriptors = [1 => ['pipe','w'], 2 => ['pipe','w']];
        $proc = @proc_open($cmd, $descriptors, $pipes);
        if (is_resource($proc)) {
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]); fclose($pipes[2]);
            proc_close($proc);
            $used = 'proc_open';
            return $stdout . ($stderr !== '' ? "\n[stderr]\n" . $stderr : '');
        }
    }
    // 2. popen
    if (usable('popen')) {
        $h = @popen($cmd . ' 2>&1', 'r');
        if (is_resource($h)) {
            $out = stream_get_contents($h);
            pclose($h);
            $used = 'popen';
            return $out;
        }
    }
    // 3. passthru (writes directly to output — capture via ob)
    if (usable('passthru')) {
        ob_start();
        @passthru($cmd . ' 2>&1');
        $used = 'passthru';
        return ob_get_clean();
    }
    // 4. exec (returns last line only by default; use array form)
    if (usable('exec')) {
        $lines = [];
        @exec($cmd . ' 2>&1', $lines);
        $used = 'exec';
        return implode("\n", $lines);
    }
    // 5. system (same caveat as passthru)
    if (usable('system')) {
        ob_start();
        @system($cmd . ' 2>&1');
        $used = 'system';
        return ob_get_clean();
    }
    // 6. shell_exec (in case it wasn't actually disabled)
    if (usable('shell_exec')) {
        $used = 'shell_exec';
        return @shell_exec($cmd . ' 2>&1');
    }
    // 7. backticks — these use shell_exec under the hood, so same fate
    // (skipped: it's the same function)

    return null;
}

/* ---------- main ---------- */
if (isset($_POST['cmd'])) {
    $raw = trim($_POST['cmd']);
    if ($raw !== '') {
        $parts = preg_split('/\s+/', $raw);
        $cmd   = implode(' ', array_map('escapeshellarg', $parts));

        $result = run_command($cmd, $used);

        if ($result === null) {
            $error = 'No execution function is available. '
                   . 'shell_exec, proc_open, popen, passthru, exec and system are all disabled or missing.';
        } elseif (trim($result) === '') {
            $output = "(ran via {$used} — no output)";
        } else {
            $output = $result;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Command Runner</title>
<style>
    :root {
        --bg: #0f172a; --panel: #1e293b; --border: #334155;
        --text: #e2e8f0; --accent: #38bdf8; --accent-hover: #0ea5e9;
        --danger: #f87171; --ok: #4ade80; --output-bg: #020617;
    }
    * { box-sizing: border-box; }
    body {
        margin: 0; min-height: 100vh;
        display: flex; align-items: center; justify-content: center;
        padding: 1.5rem;
        font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
        background: radial-gradient(circle at top, #1e293b, var(--bg) 60%);
        color: var(--text);
    }
    .container {
        width: 100%; max-width: 680px;
        background: var(--panel);
        border: 1px solid var(--border);
        border-radius: 14px;
        padding: 1.75rem;
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
    }
    h1 { margin: 0 0 0.4rem; font-size: 1.35rem; font-weight: 600; }
    .meta { margin: 0 0 1.25rem; font-size: 0.8rem; color: #94a3b8; }
    .meta code { color: var(--ok); }
    form { display: flex; gap: 0.6rem; flex-wrap: wrap; }
    input[name="cmd"] {
        flex: 1 1 240px;
        padding: 0.7rem 0.9rem;
        font-size: 0.95rem;
        font-family: ui-monospace, "SF Mono", Menlo, Consolas, monospace;
        color: var(--text);
        background: var(--output-bg);
        border: 1px solid var(--border);
        border-radius: 9px;
        outline: none;
    }
    input[name="cmd"]::placeholder { color: #64748b; }
    input[name="cmd"]:focus {
        border-color: var(--accent);
        box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.18);
    }
    button {
        padding: 0.7rem 1.3rem;
        font-size: 0.95rem; font-weight: 600;
        color: #04121f; background: var(--accent);
        border: none; border-radius: 9px; cursor: pointer;
    }
    button:hover { background: var(--accent-hover); }
    .output, .error {
        margin: 1.25rem 0 0;
        padding: 1rem;
        background: var(--output-bg);
        border: 1px solid var(--border);
        border-radius: 9px;
        font-family: ui-monospace, "SF Mono", Menlo, Consolas, monospace;
        font-size: 0.875rem;
        line-height: 1.5;
        white-space: pre-wrap;
        word-break: break-word;
        overflow-x: auto;
    }
    .output { color: #a5f3fc; }
    .error { color: var(--danger); border-color: rgba(248,113,113,0.3); }
</style>
</head>
<body>
<div class="container">
    <h1>Command Runner</h1>
    <p class="meta">Shell backend: <code><?= htmlspecialchars($used ?: 'none yet') ?></code></p>

    <form method="post">
        <input name="cmd" placeholder="ls / pwd / whoami ..." autocomplete="off" autofocus>
        <button type="submit">Run</button>
    </form>

    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php elseif ($output !== ''): ?>
        <pre class="output"><?= htmlspecialchars($output) ?></pre>
    <?php endif; ?>
</div>
</body>
</html>