<?php
// AIR BOT CORE CRAWLER ENGINE (NO AI KEY REQUIRED)

set_time_limit(60);

$start_url = $_POST['url'] ?? "https://airecords.uk/";
$max_depth = 2;
$max_pages = 10;

function fetch_page($url) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_USERAGENT => "AIRBOT-Crawler/1.0"
    ]);

    $html = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$html || $code >= 400) return null;

    return $html;
}

function extract_links($html, $base_url) {
    libxml_use_internal_errors(true);

    $dom = new DOMDocument();
    $dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    $links = [];

    foreach ($xpath->query("//a[@href]") as $a) {
        $href = trim($a->getAttribute("href"));

        if (!$href) continue;

        if (strpos($href, "http") !== 0) {
            if ($href[0] === "/") {
                $parts = parse_url($base_url);
                $href = $parts["scheme"] . "://" . $parts["host"] . $href;
            } else {
                continue;
            }
        }

        $text = trim($a->nodeValue);

        $links[] = [
            "text" => $text ?: "[link]",
            "url" => $href
        ];
    }

    return $links;
}

function extract_text($html) {
    $text = strip_tags($html);
    $text = preg_replace('/\s+/', ' ', $text);
    return substr($text, 0, 3000);
}

function classify_link($url, $text) {
    $score = 0;
    $labels = [];

    $haystack = strtolower($url . " " . $text);

    if (strpos($haystack, "apply") !== false) {
        $score += 3;
        $labels[] = "APPLICATION";
    }

    if (strpos($haystack, "audition") !== false) {
        $score += 3;
        $labels[] = "AUDITION";
    }

    if (strpos($haystack, "submit") !== false) {
        $score += 2;
        $labels[] = "SUBMISSION";
    }

    if (strpos($haystack, "contact") !== false) {
        $score += 1;
        $labels[] = "CONTACT";
    }

    if (strpos($haystack, "demo") !== false) {
        $score += 2;
        $labels[] = "DEMO";
    }

    return [
        "score" => $score,
        "labels" => $labels
    ];
}

function crawl($start_url, $max_depth, $max_pages) {

    $visited = [];
    $queue = [[$start_url, 0]];
    $results = [];
    $opportunities = [];

    while (!empty($queue) && count($visited) < $max_pages) {

        [$url, $depth] = array_shift($queue);

        if (isset($visited[$url]) || $depth > $max_depth) continue;

        $visited[$url] = true;

        $html = fetch_page($url);
        if (!$html) continue;

        $links = extract_links($html, $url);
        $text = extract_text($html);

        foreach ($links as $link) {
            $classification = classify_link($link["url"], $link["text"]);

            if ($classification["score"] > 0) {
                $opportunities[] = [
                    "source" => $url,
                    "label" => $classification["labels"],
                    "url" => $link["url"],
                    "text" => $link["text"]
                ];
            }

            if ($depth < $max_depth) {
                $queue[] = [$link["url"], $depth + 1];
            }
        }

        $results[] = [
            "url" => $url,
            "text_sample" => $text,
            "link_count" => count($links)
        ];
    }

    return [
        "pages_crawled" => $results,
        "opportunities" => $opportunities
    ];
}

$data = [];
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $data = crawl($start_url, $max_depth, $max_pages);
}
?>

<!DOCTYPE html>
<html>
<head>
<title>AIR BOT Crawler Core</title>
<style>
body { font-family: Arial; background:#0f0f12; color:#eee; padding:30px; }
.box { max-width:900px; margin:auto; background:#1b1b22; padding:20px; border-radius:10px; }
input,button { width:100%; padding:10px; margin:10px 0; }
button { background:#0070f3; color:#fff; border:0; }
pre { white-space:pre-wrap; background:#000; padding:10px; }
</style>
</head>
<body>

<div class="box">
<h2>AIR BOT — Core Crawler (No Key)</h2>

<form method="POST">
<input name="url" value="<?= htmlspecialchars($start_url) ?>">
<button type="submit">Run Crawl</button>
</form>

<?php if (!empty($data)): ?>
<pre><?= json_encode($data, JSON_PRETTY_PRINT) ?></pre>
<?php endif; ?>

</div>

</body>
</html>