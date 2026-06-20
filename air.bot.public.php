<?php
// index.php

// Initialize variables for the dashboard view template state
$response_output = "";
$target_url = isset($_POST['url']) ? htmlspecialchars($_POST['url']) : "https://airecords.uk/";
$objective = isset($_POST['objective']) ? htmlspecialchars($_POST['objective']) : "Check if there is a talent scout or audition page available on this domain and tell me how artists can submit their details.";

// Helper function to fetch, clean text, and extract links dynamically
function browse_page_php($url) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    
    $html = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$html || $http_code !== 200) {
        return ['error' => "Failed to fetch URL. HTTP Code: $http_code"];
    }

    $doc = new DOMDocument();
    libxml_use_internal_errors(true);
    $doc->loadHTML(mb_convert_encoding($html, 'HTML-ENTITIES', 'UTF-8'));
    libxml_clear_errors();

    $xpath = new DOMXPath($doc);

    // Strip out heavy/noisy elements to keep content clean
    $elements_to_remove = $xpath->query('//script | //style | //nav | //footer | //header | //iframe');
    foreach ($elements_to_remove as $element) {
        $element->parentNode->removeChild($element);
    }

    // Extract hyperlinks from the target page
    $links = [];
    $hrefs = $xpath->query('//a[@href]');
    foreach ($hrefs as $href) {
        $url_path = $href->getAttribute('href');
        $text = trim($href->nodeValue);
        
        // Convert relative URLs to absolute ones
        if (strpos($url_path, 'http') !== 0 && strpos($url_path, '/') === 0) {
            $url_path = rtrim($url, '/') . $url_path;
        }
        
        if (strpos($url_path, 'http') === 0) {
            $link_text = $text ?: '[Link]';
            if (!in_array($url_path, array_column($links, 'url'))) {
                $links[] = ['text' => $link_text, 'url' => $url_path];
            }
        }
        if (count($links) >= 25) break; 
    }

    $body_text = trim($doc->documentElement->nodeValue);
    $body_text = preg_replace('/\s+/', ' ', $body_text); 

    return [
        'current_url' => $url,
        'page_text_snippet' => substr($body_text, 0, 4000),
        'available_links' => $links
    ];
}

// Check if form was submitted by the user
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // =========================================================================
    // 🔑 API KEY CONFIGURATION PLACEHOLDER
    // Swap the text inside the quotation marks with your secret 'sk-proj-...' key
    // =========================================================================
    $openai_api_key = "YOUR_OPENAI_API_KEY_HERE"; 
    // =========================================================================

    if (empty($openai_api_key) || $openai_api_key === "YOUR_OPENAI_API_KEY_HERE") {
        $response_output = "❌ Error: Please open index.php and insert your valid OpenAI API Key key configuration line.";
    } else {
        $posted_url = $_POST['url'];
        $posted_objective = $_POST['objective'];

        // Execute background scraper routing
        $web_data = browse_page_php($posted_url);

        if (isset($web_data['error'])) {
            $response_output = "❌ " . $web_data['error'];
        } else {
            // Package payload array for transmission to OpenAI API endpoint
            $openai_url = "https://api.openai.com/v1/chat/completions";
            $payload = [
                "model" => "gpt-4o-mini",
                "messages" => [
                    [
                        "role" => "system",
                        "content" => "You are an AI Web Agent dashboard assistant. Analyze the web page data provided and answer the objective clearly. Use line breaks and Markdown for nice layout formatting."
                    ],
                    [
                        "role" => "user",
                        "content" => "Web Content Data:\n" . json_encode($web_data) . "\n\nUser Objective: " . $posted_objective
                    ]
                ]
            ];

            $ch = curl_init($openai_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Content-Type: application/json",
                "Authorization: Bearer " . $openai_api_key
            ]);

            $response = curl_exec($ch);
            curl_close($ch);

            $response_data = json_decode($response, true);

            if (isset($response_data['choices'][0]['message']['content'])) {
                $response_output = $response_data['choices'][0]['message']['content'];
            } else {
                $response_output = "❌ API Error: Unable to retrieve a proper response from the model. Verify billing status and credentials.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>AI Live Link-Reader Agent Dashboard</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #0f0f12; color: #f0f0f5; margin: 0; padding: 40px 20px; }
        .container { max-width: 750px; margin: 0 auto; background: #1a1a24; padding: 35px; border-radius: 16px; border: 1px solid #2d2d3d; box-shadow: 0 10px 30px rgba(0,0,0,0.5); }
        h1 { margin-top: 0; color: #fff; font-size: 24px; font-weight: 700; border-bottom: 1px solid #2d2d3d; padding-bottom: 15px; }
        .form-group { margin-top: 20px; margin-bottom: 20px; }
        label { display: block; font-weight: 600; margin-bottom: 8px; color: #8a8a9e; font-size: 14px; text-transform: uppercase; letter-spacing: 0.5px; }
        input[type="text"], textarea { width: 100%; padding: 14px; background: #111116; border: 1px solid #2d2d3d; border-radius: 8px; box-sizing: border-box; font-size: 15px; color: #fff; transition: border-color 0.2s; }
        input[type="text"]:focus, textarea:focus { border-color: #0070f3; outline: none; }
        textarea { height: 100px; resize: vertical; line-height: 1.5; }
        button { background: #0070f3; color: white; border: none; padding: 14px 28px; font-size: 15px; font-weight: 600; border-radius: 8px; cursor: pointer; transition: background 0.2s, transform 0.1s; width: 100%; }
        button:hover { background: #0051a8; }
        button:active { transform: scale(0.99); }
        .results-box { margin-top: 35px; background: #111116; border-left: 4px solid #0070f3; border-radius: 4px 12px 12px 4px; padding: 25px; border-top: 1px solid #2d2d3d; border-right: 1px solid #2d2d3d; border-bottom: 1px solid #2d2d3d; }
        .results-box h2 { margin-top: 0; font-size: 13px; color: #0070f3; text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 15px; }
        .output { white-space: pre-wrap; line-height: 1.6; font-size: 15px; color: #e1e1e8; }
        .loader { display: none; color: #8a8a9e; font-style: italic; margin-top: 15px; text-align: center; font-size: 14px; background: #111116; padding: 12px; border-radius: 6px; border: 1px dashed #2d2d3d; }
    </style>
    <script>
        // Smooth loading feedback sequence trigger
        function showLoading() {
            document.getElementById('submitBtn').style.display = 'none';
            document.getElementById('loader').style.display = 'block';
        }
    </script>
</head>
<body>

<div class="container" role="main">
    <h1>🕵️‍♂️ AI Dynamic Link-Reader Dashboard</h1>
    
    <form method="POST" action="" onsubmit="showLoading()" aria-label="Live Agent Scraper Controller">
        <div class="form-group">
            <label for="url">Target Web URL Address:</label>
            <input type="text" id="url" name="url" value="<?php echo $target_url; ?>" required autocomplete="off">
        </div>
        
        <div class="form-group">
            <label for="objective">Analysis Objective Instructions:</label>
            <textarea id="objective" name="objective" required><?php echo $objective; ?></textarea>
        </div>
        
        <button type="submit" id="submitBtn">Execute Live Agent Crawl</button>
        <div id="loader" class="loader" aria-live="assertive">⚙️ Agent is crawling the remote site layout and retrieving AI analysis... Please wait...</div>
    </form>

    <?php if (!empty($response_output)): ?>
        <section class="results-box" aria-label="Dynamic Processing Response Output Container">
            <h2>🎯 Live Agent Output Report</h2>
            <div class="output"><?php echo htmlspecialchars($response_output); ?></div>
        </section>
    <?php endif; ?>
</div>

</body>
</html>
