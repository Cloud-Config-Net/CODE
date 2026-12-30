<?php
/**
 * NETCLOUD - Secure Admin Panel & Smart Truth Radar [ PRO EDITION ]
 * File Name: admin.php
 */

session_start();
date_default_timezone_set('Africa/Tunis');

// === UNIFIED SECURITY CHECK ===
if (!isset($_SESSION['main_logged']) || $_SESSION['main_logged'] !== true) {
    header("Location: index.php"); 
    exit;
}

$dbFile = __DIR__ . '/db.json';
$db = json_decode(file_exists($dbFile) ? file_get_contents($dbFile) : '[]', true) ?: [];

$redirectBack = !empty($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : 'admin.php';

// Logout action
if (isset($_GET['logout'])) {
    unset($_SESSION['main_logged']);
    header("Location: index.php"); exit;
}

// Delete SINGLE item action
if (isset($_GET['delete'])) {
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['delete']);
    if (isset($db[$id])) { 
        @unlink($db[$id]['real_path']); 
        unset($db[$id]); 
        file_put_contents($dbFile, json_encode($db), LOCK_EX); 
    }
    header("Location: " . $redirectBack); exit;
}

// Re-Open / Reset Link Action
if (isset($_GET['reopen'])) {
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['reopen']);
    if (isset($db[$id])) {
        $db[$id]['downloads'] = 0;
        $db[$id]['expires'] = time() + 300; // Extend 5 minutes
        $db[$id]['paused'] = false;
        $db[$id]['locked_ua'] = null;
        $db[$id]['locked_device'] = null;
        $db[$id]['locked_ip'] = null;
        $db[$id]['first_success_time'] = 0;
        $db[$id]['logs'][] = [
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'Admin',
            'ua' => 'Admin Panel',
            'device' => 'ADMINISTRATOR',
            'client' => 'Admin Action',
            'time' => time(),
            'status' => 'Success',
            'reason' => 'MANUAL RE-OPEN'
        ];
        file_put_contents($dbFile, json_encode($db), LOCK_EX);
    }
    header("Location: " . $redirectBack); exit;
}

// Pause / Stop Link Action
if (isset($_GET['pause'])) {
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['pause']);
    if (isset($db[$id])) {
        $db[$id]['paused'] = true;
        $db[$id]['logs'][] = [
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'Admin',
            'ua' => 'Admin Panel',
            'device' => 'ADMINISTRATOR',
            'client' => 'Admin Action',
            'time' => time(),
            'status' => 'Blocked',
            'reason' => 'MANUAL PAUSE'
        ];
        file_put_contents($dbFile, json_encode($db), LOCK_EX);
    }
    header("Location: " . $redirectBack); exit;
}

// Resume / Start Link Action
if (isset($_GET['resume'])) {
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['resume']);
    if (isset($db[$id])) {
        $db[$id]['paused'] = false;
        $db[$id]['logs'][] = [
            'ip' => $_SERVER['REMOTE_ADDR'] ?? 'Admin',
            'ua' => 'Admin Panel',
            'device' => 'ADMINISTRATOR',
            'client' => 'Admin Action',
            'time' => time(),
            'status' => 'Success',
            'reason' => 'MANUAL RESUME'
        ];
        file_put_contents($dbFile, json_encode($db), LOCK_EX);
    }
    header("Location: " . $redirectBack); exit;
}

// Delete ALL items action
if (isset($_GET['delete_all'])) {
    foreach ($db as $id => $d) {
        @unlink($d['real_path']); 
    }
    $db = []; 
    file_put_contents($dbFile, json_encode($db), LOCK_EX); 
    header("Location: admin.php"); exit;
}

// Calculate Global Statistics
$totalLinks = count($db);
$totalDownloads = 0;
$totalRequests = 0;
$successfulRequests = 0;
$blockedRequests = 0;
$expiredLinks = 0;

foreach ($db as $d) {
    $totalDownloads += $d['downloads'];
    $totalRequests += count($d['logs']);
    foreach ($d['logs'] as $log) {
        if ($log['status'] === 'Success') $successfulRequests++;
        else $blockedRequests++;
    }
    if (time() > $d['expires'] || ($d['limit'] > 0 && $d['downloads'] >= $d['limit'])) {
        $expiredLinks++;
    }
}

// ==========================================
// Smart Server-Side Search & Pagination
// ==========================================
$searchQuery = trim($_GET['q'] ?? '');
$filteredDb = array_reverse($db, true);
$host = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');

if ($searchQuery !== '') {
    $rawInput = strtolower($searchQuery);
    $cleanInput = preg_replace('#^https?://#i', '', $rawInput);
    $extractedPart = '';

    if (strpos($cleanInput, '/') !== false) {
        $parts = explode('/', $cleanInput);
        $afterSlash = explode('#', end($parts))[0];
        if (strpos($afterSlash, 'c=') !== false) {
            $cParts = explode('c=', $afterSlash);
            $afterSlash = explode('&', end($cParts))[0];
        } else {
            $afterSlash = explode('?', $afterSlash)[0];
        }
        $extractedPart = trim($afterSlash);
    }

    $filteredDb = array_filter($filteredDb, function($d, $id) use ($rawInput, $cleanInput, $extractedPart, $host) {
        $idLower = strtolower($id);
        $idWithExt = $idLower . '.hc';
        $fullLink = strtolower("https://" . $host . '/' . $id . '.hc');
        $origName = strtolower($d['original_name'] ?? '');
        $device = strtolower($d['locked_device'] ?? '');
        $lockedIp = strtolower($d['locked_ip'] ?? '');

        $matchExtracted = ($extractedPart !== '') && (
            $idLower === preg_replace('/\.hc$/i', '', $extractedPart) ||
            strpos($idWithExt, $extractedPart) === 0
        );

        return (
            strpos($idLower, $rawInput) !== false ||
            strpos($idWithExt, $rawInput) !== false ||
            strpos($fullLink, $rawInput) !== false ||
            strpos($fullLink, $cleanInput) !== false ||
            strpos($origName, $rawInput) !== false ||
            strpos($device, $rawInput) !== false ||
            strpos($lockedIp, $rawInput) !== false ||
            $matchExtracted
        );
    }, ARRAY_FILTER_USE_BOTH);
}

$perPage = 25;
$totalFiltered = count($filteredDb);
$totalPages = max(1, (int)ceil($totalFiltered / $perPage));
$currentPage = isset($_GET['page']) ? max(1, min($totalPages, (int)$_GET['page'])) : 1;
$offset = ($currentPage - 1) * $perPage;
$pagedDb = array_slice($filteredDb, $offset, $perPage, true);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate" />
    <meta http-equiv="Pragma" content="no-cache" />
    <meta http-equiv="Expires" content="0" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>NETCLOUD | RADAR SPACE PRO</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Oswald:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { -webkit-tap-highlight-color: transparent; } 
        body { background-color: #030a14; overflow-x: hidden; font-family: 'Oswald', sans-serif; letter-spacing: 0.5px; text-transform: uppercase; color: #cbd5e1; }
        input, button, select, textarea { font-family: 'Oswald', sans-serif; letter-spacing: 0.5px; text-transform: uppercase; }
        
        .glass-panel { 
            background: rgba(10, 15, 30, 0.75); 
            backdrop-filter: blur(16px); 
            border: 1px solid rgba(56, 189, 248, 0.2); 
            box-shadow: 0 15px 35px rgba(0,0,0,0.5), inset 0 0 20px rgba(56, 189, 248, 0.05); 
        }
        .blue-glow-text { text-shadow: 0 0 10px rgba(56, 189, 248, 0.6), 0 0 20px rgba(56, 189, 248, 0.3); }

        .custom-scroll::-webkit-scrollbar { width: 5px; height: 5px; }
        .custom-scroll::-webkit-scrollbar-track { background: transparent; }
        .custom-scroll::-webkit-scrollbar-thumb { background: #38bdf8; border-radius: 10px; }
        .smooth-transition { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .glow-hover:hover { filter: drop-shadow(0 0 15px rgba(56, 189, 248, 0.4)); }
        tbody tr { transition: all 0.2s ease; }
        tbody tr:hover { background-color: rgba(56, 189, 248, 0.05); }

        @keyframes float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-12px); } }
        .bg-orb { position: fixed; border-radius: 50%; filter: blur(150px); z-index: -1; animation: float 6s ease-in-out infinite alternate; pointer-events: none; }
    </style>
</head>
<body class="min-h-screen flex items-center justify-center p-3 sm:p-6 relative">

    <div class="bg-orb top-[-10%] left-[-10%] w-[500px] h-[500px] bg-blue-600 opacity-20"></div>
    <div class="bg-orb bottom-[-10%] right-[-10%] w-[450px] h-[450px] bg-cyan-400 opacity-20" style="animation-delay: -3s;"></div>

    <div class="w-full max-w-6xl my-auto py-6 z-10 relative">
        
        <!-- Header Section -->
        <div class="flex flex-col md:flex-row justify-between items-center mb-8 gap-6 glass-panel p-6 rounded-2xl relative overflow-hidden">
            <div class="absolute top-0 right-0 w-64 h-64 bg-cyan-500 rounded-full blur-[120px] opacity-10 pointer-events-none"></div>

            <div class="text-center md:text-left z-10 flex flex-col md:items-start items-center">
                <h1 class="text-3xl sm:text-4xl font-bold flex flex-col md:flex-row items-center gap-2 drop-shadow-lg smooth-transition">
                    <span class="text-transparent bg-clip-text bg-gradient-to-r from-blue-400 to-cyan-300 blue-glow-text">RADAR LINK PRO</span>
                </h1>
                <p class="text-[12px] sm:text-[13px] tracking-widest text-blue-300/75 mt-2 bg-[#080f1e]/90 border border-blue-900/40 px-3.5 py-1.5 rounded-full font-bold">
                    <i class="fa-solid fa-satellite-dish text-cyan-400 mr-1.5"></i> SMART TRUTH & TRAFFIC ANALYTICS
                </p>
            </div>
            
            <div class="flex flex-col sm:flex-row gap-3 z-10 justify-center md:justify-end items-center w-full md:w-auto">
                <!-- Action Icons Group -->
                <div class="flex items-center justify-center gap-3.5 shrink-0">
                    <!-- 1. Home / Upload Page -->
                    <a href="index.php" title="Upload Page (Home)" class="bg-[#080f1e]/80 hover:bg-[#0a1428] border border-blue-900/40 hover:border-cyan-400 text-cyan-400 w-12 h-12 flex items-center justify-center rounded-xl transition-all shadow-lg glow-hover">
                        <i class="fa-solid fa-house text-xl"></i>
                    </a>

                    <div class="w-px h-7 bg-cyan-500/35 shrink-0"></div>

                    <!-- 2. Refresh / Show All Links -->
                    <a href="admin.php" title="Refresh & Show All Links" class="bg-[#080f1e]/80 hover:bg-[#0a1428] border border-blue-900/40 hover:border-cyan-400 text-cyan-400 w-12 h-12 flex items-center justify-center rounded-xl transition-all shadow-lg glow-hover">
                        <i class="fa-solid fa-arrows-rotate text-xl"></i>
                    </a>

                    <div class="w-px h-7 bg-cyan-500/35 shrink-0"></div>
                    
                    <!-- 3. Delete All Links -->
                    <a href="?delete_all=1" title="Delete All Links" onclick="return confirm('WARNING: DELETE ALL LINKS AND LOGS?')" class="bg-[#1a0f14]/80 hover:bg-red-900/40 border border-red-900/40 hover:border-red-500 text-red-500 w-12 h-12 flex items-center justify-center rounded-xl transition-all shadow-lg">
                        <i class="fa-solid fa-dumpster-fire text-xl"></i>
                    </a>
                </div>

                <!-- Search Form -->
                <form method="GET" action="admin.php" class="relative group flex items-center w-full sm:w-72 md:w-80 lg:w-96">
                    <input type="text" name="q" id="searchInput" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="SEARCH LINK, CODE OR FILE..." class="bg-[#080f1e]/90 border border-blue-900/40 focus:border-cyan-400 text-cyan-400 h-12 px-4 <?= $searchQuery !== '' ? 'pr-16' : 'pr-11' ?> rounded-xl shadow-lg text-[12px] sm:text-[13px] font-bold outline-none w-full placeholder-blue-800/60">
                    <?php if($searchQuery !== ''): ?>
                        <a href="admin.php" title="Clear Search" class="absolute right-10 top-1/2 -translate-y-1/2 text-red-400 hover:text-red-300 text-sm px-1.5">
                            <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php endif; ?>
                    <button type="submit" title="Search" class="absolute right-3.5 top-1/2 -translate-y-1/2 text-cyan-400 hover:text-cyan-300 text-base">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </button>
                </form>
            </div>
        </div>

        <!-- Statistics Grid -->
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3 sm:gap-4 mb-8">
            <div class="glass-panel rounded-xl p-4 glow-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-blue-300/70 text-[12px] font-bold">TOTAL LINKS</p>
                        <p class="text-cyan-400 text-2xl sm:text-3xl font-bold mt-1"><?= $totalLinks ?></p>
                    </div>
                    <i class="fa-solid fa-link text-cyan-400 text-2xl sm:text-3xl opacity-30"></i>
                </div>
            </div>

            <div class="glass-panel rounded-xl p-4 glow-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-blue-300/70 text-[12px] font-bold">DOWNLOADS</p>
                        <p class="text-cyan-400 text-2xl sm:text-3xl font-bold mt-1"><?= $totalDownloads ?></p>
                    </div>
                    <i class="fa-solid fa-download text-cyan-400 text-2xl sm:text-3xl opacity-30"></i>
                </div>
            </div>

            <div class="glass-panel rounded-xl p-4 glow-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-blue-300/70 text-[12px] font-bold">REQUESTS</p>
                        <p class="text-cyan-400 text-2xl sm:text-3xl font-bold mt-1"><?= $totalRequests ?></p>
                    </div>
                    <i class="fa-solid fa-radar text-cyan-400 text-2xl sm:text-3xl opacity-30"></i>
                </div>
            </div>

            <div class="glass-panel rounded-xl p-4 glow-hover">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-blue-300/70 text-[12px] font-bold">SUCCESS</p>
                        <p class="text-[#22c55e] text-2xl sm:text-3xl font-bold mt-1"><?= $successfulRequests ?></p>
                    </div>
                    <i class="fa-solid fa-check-circle text-[#22c55e] text-2xl sm:text-3xl opacity-30"></i>
                </div>
            </div>

            <div class="glass-panel rounded-xl p-4 glow-hover col-span-2 md:col-span-1">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-blue-300/70 text-[12px] font-bold">BLOCKED</p>
                        <p class="text-red-500 text-2xl sm:text-3xl font-bold mt-1"><?= $blockedRequests ?></p>
                    </div>
                    <i class="fa-solid fa-ban text-red-500 text-2xl sm:text-3xl opacity-30"></i>
                </div>
            </div>
        </div>

        <!-- Results Info Bar -->
        <?php if($searchQuery !== ''): ?>
            <div class="mb-4 flex items-center justify-between bg-[#080f1e]/90 border border-cyan-500/30 px-4 py-2.5 rounded-xl text-[12px] font-bold text-cyan-300">
                <span><i class="fa-solid fa-filter mr-1.5"></i> SEARCH RESULTS: <?= $totalFiltered ?> FOUND</span>
                <a href="admin.php" class="text-red-400 hover:underline">SHOW ALL</a>
            </div>
        <?php endif; ?>

        <!-- Links Feed Container -->
        <div class="space-y-6" id="linksContainer">
            <?php if(!empty($pagedDb)): ?>
                <?php foreach($pagedDb as $id => $d): 
                    $isPaused = !empty($d['paused']);
                    $isExpired = time() > $d['expires'];
                    $isLimited = $d['limit'] > 0 && $d['downloads'] >= $d['limit'];

                    if ($isPaused) {
                        $statusHtml = '<span class="bg-amber-500/10 text-amber-400 px-3 py-1.5 rounded-lg text-[11px] sm:text-[12px] font-bold tracking-widest border border-amber-500/40 inline-flex items-center gap-1.5"><i class="fa-solid fa-pause"></i> PAUSED</span>';
                    } elseif ($isExpired || $isLimited) {
                        $statusHtml = '<span class="bg-[#1a0f14]/80 text-red-500 px-3 py-1.5 rounded-lg text-[11px] sm:text-[12px] font-bold tracking-widest border border-red-900/50 inline-flex items-center gap-1.5"><i class="fa-solid fa-ban"></i> EXPIRED</span>';
                    } else {
                        $statusHtml = '<span class="bg-cyan-500/10 text-cyan-400 px-3 py-1.5 rounded-lg text-[11px] sm:text-[12px] font-bold tracking-widest border border-cyan-400/30 inline-flex items-center gap-1.5"><i class="fa-solid fa-circle-check"></i> ACTIVE</span>';
                    }
                    
                    $expiresIn = max(0, $d['expires'] - time());
                    $expiresInHours = floor($expiresIn / 3600);
                    $expiresInMins = floor(($expiresIn % 3600) / 60);

                    $fullLink = "https://" . $host . '/' . $id . '.hc';

                    // Truth Verdict Calculation
                    $verdictText = "NO ACTIVITY YET";
                    $verdictClass = "text-slate-400 bg-slate-800/40 border-slate-700/40";
                    if (!empty($d['logs'])) {
                        $lastLog = end($d['logs']);
                        $successCount = 0;
                        $diffDeviceAttempt = false;
                        foreach($d['logs'] as $lg) {
                            if ($lg['status'] === 'Success') $successCount++;
                            if (isset($lg['reason']) && $lg['reason'] === 'DIFF DEVICE') $diffDeviceAttempt = true;
                        }
                        if ($diffDeviceAttempt) {
                            $verdictText = "⚠ LIAR: SHARED WITH ANOTHER DEVICE";
                            $verdictClass = "text-red-400 bg-red-950/40 border-red-900/60 animate-pulse";
                        } elseif ($successCount > 0 && $lastLog['status'] === 'Failed') {
                            $verdictText = "ℹ CUSTOMER TELLS TRUTH: RETRY AFTER SUCCESS";
                            $verdictClass = "text-amber-400 bg-amber-950/40 border-amber-900/60";
                        } elseif ($successCount > 0) {
                            $verdictText = "✔ DELIVERED & DOWNLOADED SUCCESSFULLY";
                            $verdictClass = "text-emerald-400 bg-emerald-950/40 border-emerald-900/60";
                        } elseif ($lastLog['status'] === 'Blocked') {
                            $verdictText = "⛔ BLOCKED (BROWSER OR BOT ATTEMPT)";
                            $verdictClass = "text-rose-400 bg-rose-950/40 border-rose-900/60";
                        }
                    }
                ?>
                <div class="glass-panel rounded-[1.5rem] p-4 sm:p-6 relative overflow-hidden group hover:border-cyan-500/40 transition-colors config-card shadow-xl">
                    
                    <!-- Top Info Card Header -->
                    <div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 border-b border-blue-900/40 pb-5 mb-5">
                        <div class="flex items-center gap-4 w-full lg:w-auto">
                            <div class="w-14 h-14 rounded-xl bg-[#080f1e]/90 border border-blue-900/40 flex items-center justify-center text-cyan-400 shrink-0 glow-hover">
                                <i class="fa-regular fa-file-code text-2xl"></i>
                            </div>
                            <div class="overflow-hidden">
                                <div class="flex items-center gap-2 flex-wrap mb-1">
                                    <span class="text-[11px] sm:text-[12px] font-bold tracking-widest text-blue-300/70 truncate">ORIGINAL: <?= htmlspecialchars($d['original_name']) ?></span>
                                    <?php if(!empty($d['locked_device'])): ?>
                                        <span class="bg-cyan-500/10 text-cyan-300 border border-cyan-400/30 px-2 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase">
                                            <i class="fa-solid fa-mobile-screen mr-1"></i> <?= htmlspecialchars($d['locked_device']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="bg-slate-800/60 text-slate-400 border border-slate-700/40 px-2 py-0.5 rounded text-[10px] font-bold tracking-wider">
                                            <i class="fa-solid fa-hourglass-start mr-1"></i> WAITING FOR DEVICE...
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <span class="font-bold text-cyan-400 text-lg sm:text-xl blue-glow-text cursor-pointer select-all" onclick="copyText('<?= $fullLink ?>', this)"><?= htmlspecialchars($id) ?>.HC <i class="fa-regular fa-copy text-xs ml-1 text-cyan-400/70"></i></span>
                            </div>
                        </div>

                        <!-- Metrics & Action Buttons -->
                        <div class="flex items-center gap-3 w-full lg:w-auto justify-between lg:justify-end flex-wrap">
                            <div class="text-right bg-[#080f1e]/80 px-3.5 py-2 rounded-xl border border-blue-900/40 glow-hover">
                                <span class="text-[10px] font-bold tracking-widest text-blue-300/70 block mb-0.5">DOWNLOADS</span>
                                <span class="text-white font-bold text-[14px] sm:text-[15px]"><?= $d['downloads'] ?> / <span class="<?= $d['limit'] > 0 ? 'text-cyan-400' : 'text-slate-500' ?>"><?= $d['limit'] > 0 ? $d['limit'] : '∞' ?></span></span>
                            </div>
                            
                            <div class="text-right bg-[#080f1e]/80 px-3.5 py-2 rounded-xl border border-blue-900/40 glow-hover">
                                <span class="text-[10px] font-bold tracking-widest text-blue-300/70 block mb-0.5">EXPIRES</span>
                                <span class="text-white font-bold text-[14px] sm:text-[15px]"><?= $expiresInHours ?>H <?= $expiresInMins ?>M</span>
                            </div>

                            <div><?= $statusHtml ?></div>

                            <div class="flex items-center gap-2">
                                <!-- Re-Open / Reset -->
                                <a href="?reopen=<?= $id ?>" title="Re-Open / Reset Link" onclick="return confirm('RESET DOWNLOAD LIMIT AND EXTEND 5 MINUTES FOR THIS LINK?')" class="bg-blue-600/20 hover:bg-blue-600/40 border border-blue-500/40 text-cyan-400 w-11 h-11 flex items-center justify-center rounded-xl transition-all shadow-md">
                                    <i class="fa-solid fa-rotate-right text-sm"></i>
                                </a>

                                <!-- Delete -->
                                <a href="?delete=<?= $id ?>" title="Delete Link" onclick="return confirm('DELETE THIS LINK PERMANENTLY?')" class="bg-[#1a0f14]/80 hover:bg-red-900/40 border border-red-900/40 text-red-500 w-11 h-11 flex items-center justify-center rounded-xl transition-all shadow-md">
                                    <i class="fa-solid fa-trash text-sm"></i>
                                </a>

                                <!-- Pause / Stop Link -->
                                <a href="?pause=<?= $id ?>" title="Stop / Pause Link" class="<?= $isPaused ? 'bg-amber-500/30 border-amber-400 text-amber-300 opacity-50 pointer-events-none' : 'bg-amber-500/10 hover:bg-amber-500/30 border-amber-500/40 text-amber-400' ?> border w-11 h-11 flex items-center justify-center rounded-xl transition-all shadow-md">
                                    <i class="fa-solid fa-pause text-sm"></i>
                                </a>

                                <!-- Start / Resume Link -->
                                <a href="?resume=<?= $id ?>" title="Start / Resume Link" class="<?= !$isPaused ? 'bg-emerald-500/20 border-emerald-500/40 text-emerald-400 opacity-50 pointer-events-none' : 'bg-emerald-500/10 hover:bg-emerald-500/30 border-emerald-500/40 text-emerald-400' ?> border w-11 h-11 flex items-center justify-center rounded-xl transition-all shadow-md">
                                    <i class="fa-solid fa-play text-sm"></i>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Truth Verdict Banner -->
                    <div class="mb-5 p-3 rounded-xl border flex items-center gap-2.5 text-[12px] sm:text-[13px] font-bold tracking-widest <?= $verdictClass ?>">
                        <i class="fa-solid fa-shield-halved text-base"></i>
                        <span>TRUTH RADAR VERDICT: <?= $verdictText ?></span>
                    </div>

                    <!-- Live Request Feed Table -->
                    <div>
                        <h4 class="text-[12px] sm:text-[13px] font-bold tracking-widest text-blue-300/75 mb-3 flex items-center bg-[#080f1e]/80 px-3.5 py-2 rounded-lg border border-blue-900/40 w-fit">
                            <i class="fa-solid fa-terminal mr-2 text-cyan-400"></i> LIVE REQUEST FEED (RADAR)
                        </h4>
                        <div class="bg-[#030a14] rounded-xl overflow-hidden border border-blue-900/40 overflow-x-auto custom-scroll shadow-inner">
                            <table class="w-full text-left whitespace-nowrap">
                                <tbody class="divide-y divide-blue-900/30">
                                    <?php if(!empty($d['logs'])): ?>
                                        <?php foreach(array_reverse($d['logs']) as $log): 
                                            $statusVal = $log['status'];
                                            $reasonStr = $log['reason'] ?? '';
                                            
                                            if ($statusVal === 'Success') {
                                                $badge = 'bg-[#22c55e]/10 text-[#22c55e] border-[#22c55e]/30';
                                                $icon = '<i class="fa-solid fa-check text-xs"></i>';
                                                $statusText = 'OPEN';
                                            } elseif ($statusVal === 'Dropped') {
                                                $badge = 'bg-amber-500/10 text-amber-400 border-amber-500/30';
                                                $icon = '<i class="fa-solid fa-triangle-exclamation text-xs"></i>';
                                                $statusText = 'NET DROP';
                                            } else {
                                                $badge = 'bg-red-500/10 text-red-500 border-red-500/30';
                                                $icon = '<i class="fa-solid fa-xmark text-xs"></i>';
                                                $statusText = 'BLOCKED';
                                            }
                                        ?>
                                        <tr class="hover:bg-[#080f1e]/70 transition duration-200">
                                            <td class="px-4 py-3.5 align-middle">
                                                <div class="flex items-center gap-2 text-blue-300/70 text-[12px] font-bold">
                                                    <i class="fa-regular fa-clock opacity-50"></i>
                                                    <span><?= date('Y-m-d H:i:s', $log['time']) ?></span>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3.5 align-middle">
                                                <div class="flex items-center gap-2 text-white text-[13px] font-bold">
                                                    <i class="fa-solid fa-location-dot text-blue-300/50"></i>
                                                    <span><?= htmlspecialchars($log['ip']) ?></span>
                                                </div>
                                            </td>
                                            <td class="px-4 py-3.5 text-[13px] font-bold text-cyan-300 align-middle">
                                                <?= htmlspecialchars($log['client']) ?>
                                                <?php if(!empty($reasonStr)): ?>
                                                    <span class="text-[10px] text-amber-300 ml-1 bg-amber-950/60 px-2 py-0.5 rounded border border-amber-800/40 font-bold"><?= $reasonStr ?></span>
                                                <?php endif; ?>
                                                <span class="text-[10px] text-blue-300/60 block truncate max-w-xs mt-1 bg-[#080f1e] px-2 py-0.5 rounded border border-blue-900/30 font-mono font-normal w-fit"><?= htmlspecialchars($log['ua']) ?></span>
                                            </td>
                                            <td class="px-4 py-3.5 text-right align-middle">
                                                <div class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg font-bold tracking-widest border text-[11px] <?= $badge ?> w-[110px]">
                                                    <?= $icon ?>
                                                    <span><?= $statusText ?></span>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td class="px-4 py-8 text-center text-blue-300/50 font-bold text-[12px] tracking-widest">
                                                <i class="fa-solid fa-ghost text-3xl block mb-2 opacity-30"></i>
                                                NO REQUEST ACTIVITY TRACKED YET.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <!-- Pagination Controls -->
                <?php if($totalPages > 1): 
                    $qParam = $searchQuery !== '' ? '&q=' . urlencode($searchQuery) : '';
                ?>
                <div class="flex items-center justify-center gap-3 pt-4">
                    <?php if($currentPage > 1): ?>
                        <a href="?page=<?= $currentPage - 1 ?><?= $qParam ?>" class="glass-panel hover:border-cyan-400 text-cyan-400 px-5 py-2.5 rounded-xl text-[13px] font-bold transition-all">
                            <i class="fa-solid fa-chevron-left mr-1"></i> PREV
                        </a>
                    <?php endif; ?>
                    <span class="bg-[#080f1e]/90 border border-blue-900/40 text-blue-300 px-4 py-2.5 rounded-xl text-[13px] font-bold">
                        PAGE <?= $currentPage ?> / <?= $totalPages ?>
                    </span>
                    <?php if($currentPage < $totalPages): ?>
                        <a href="?page=<?= $currentPage + 1 ?><?= $qParam ?>" class="glass-panel hover:border-cyan-400 text-cyan-400 px-5 py-2.5 rounded-xl text-[13px] font-bold transition-all">
                            NEXT <i class="fa-solid fa-chevron-right ml-1"></i>
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>

            <?php else: ?>
                <div class="text-center py-20 border-2 border-dashed border-blue-900/50 rounded-[2rem] bg-gradient-to-b from-[#080f1e]/80 to-[#030a14]">
                    <div class="w-20 h-20 bg-[#080f1e] border border-blue-900/40 rounded-full flex items-center justify-center mx-auto mb-5 shadow-lg">
                        <i class="fa-solid fa-satellite text-4xl text-cyan-400"></i>
                    </div>
                    <p class="text-blue-300/70 text-[14px] font-bold tracking-widest">
                        <?= $searchQuery !== '' ? 'NO MATCHING LINKS FOUND.' : 'NO CLOUD CONFIG LINKS CREATED YET.' ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- JavaScript Tools -->
    <script>
        function copyText(text, elem) {
            const onSuccess = () => {
                let originalHTML = elem.innerHTML;
                elem.innerHTML = '<span class="text-emerald-400"><i class="fa-solid fa-check"></i> COPIED!</span>';
                setTimeout(() => { elem.innerHTML = originalHTML; }, 1500);
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(onSuccess).catch(() => {
                    fallbackCopy(text);
                    onSuccess();
                });
            } else {
                fallbackCopy(text);
                onSuccess();
            }
        }

        function fallbackCopy(text) {
            let ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            try { document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(ta);
        }

        // Auto-reload every 60s only on Page 1 and when not searching
        setInterval(() => {
            let searchVal = document.getElementById('searchInput');
            let isPageOne = <?= $currentPage === 1 ? 'true' : 'false' ?>;
            if (isPageOne && searchVal && searchVal.value.trim() === '') {
                location.reload();
            }
        }, 60000);
    </script>
</body>
</html>
