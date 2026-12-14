<?php
    header('Content-Type: application/json; charset=utf-8');
    
    require_once __DIR__ . "/../../entities/Robots.php";
    
    // ---------------------------------------------------------------------------
    // Configurações
    // ---------------------------------------------------------------------------
    const MAX_DEPTH      = 3;                 // profundidade máxima do rastreio
    const MAX_PAGES      = 100;               // limite de URLs visitadas por requisição
    const MAX_SECONDS    = 90;                // orçamento de tempo total
    const MAX_REDIRECTS  = 5;                 // redirecionamentos por URL
    const MAX_BODY_BYTES = 2 * 1024 * 1024;   // 2 MB por página
    const USER_AGENT     = 'BrokenLinkChecker/1.0';
    
    // ---------------------------------------------------------------------------
    // Utilitários de URL
    // ---------------------------------------------------------------------------
    // Remove fragmento (#) e barra final redundante
    function normalizeUrl($url) {
        $url = explode('#', $url, 2)[0];
        return rtrim($url, '/');
    }
    
    // Converte link relativo em URL absoluta (preserva porta e query string)
    function makeAbsoluteUrl($base, $relative) {
        $relative = trim($relative);
    
        // Já possui esquema (http:, https:, mailto: ...)
        if (preg_match('#^[a-z][a-z0-9+.\-]*:#i', $relative)) {
            return $relative;
        }
    
        $b = parse_url($base);
        if (!isset($b['scheme'], $b['host'])) {
            return $relative;
        }
        $origin = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
    
        // Protocol-relative: //host/caminho
        if (strpos($relative, '//') === 0) {
            return $b['scheme'] . ':' . $relative;
        }
    
        $r = parse_url($relative);
        if ($r === false) {
            return $relative;
        }
        $relPath = $r['path'] ?? '';
        $query   = $r['query'] ?? null;
    
        if ($relPath === '') {
            // Ex.: "?page=2" -> mantém o caminho da base
            $path = $b['path'] ?? '/';
            if ($query === null) {
                $query = $b['query'] ?? null;
            }
        } elseif ($relPath[0] === '/') {
            $path = $relPath;
        } else {
            $basePath = $b['path'] ?? '/';
            $path = preg_replace('#/[^/]*$#', '/', $basePath) . $relPath;
        }
    
        // Resolve "." e ".."
        $segments = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($segments);
            } else {
                $segments[] = $part;
            }
        }
    
        return $origin . '/' . implode('/', $segments) . ($query !== null ? '?' . $query : '');
    }
    
    // Compara hosts exatamente (ignorando "www.")
    function isSameHost($host, $domain) {
        $strip = function ($h) {
            $h = strtolower((string)$h);
            return strpos($h, 'www.') === 0 ? substr($h, 4) : $h;
        };
        return $strip($host) === $strip($domain);
    }
    
    // ---------------------------------------------------------------------------
    // Requisições HTTP (com proteção contra SSRF)
    // ---------------------------------------------------------------------------
    
    // Resolve o host e garante que nenhum IP seja privado/reservado.
    // Retorna [ip, erro].
    function resolveSafeIp($host) {
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
    
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, $flags)
                ? [$host, null]
                : [null, 'Blocked address'];
        }
    
        $ips = gethostbynamel($host);
        if (!$ips) {
            return [null, 'Non-Existent Website'];
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, $flags)) {
                return [null, 'Blocked address'];
            }
        }
        return [$ips[0], null];
    }
    
    /**
     * Faz uma requisição seguindo redirecionamentos manualmente, validando cada salto.
     * Retorna ['code' => int, 'headers' => array, 'body' => string, 'finalUrl' => string, 'error' => ?string]
     */
    function fetchUrl($url, $method = 'GET') {
        $result = ['code' => 0, 'headers' => [], 'body' => '', 'finalUrl' => $url, 'error' => null];
    
        for ($hop = 0; $hop <= MAX_REDIRECTS; $hop++) {
            $parts  = parse_url($url);
            $scheme = strtolower($parts['scheme'] ?? '');
    
            if (!in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
                $result['error'] = 'Invalid URL';
                return $result;
            }
    
            $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
            [$ip, $error] = resolveSafeIp($parts['host']);
            if ($error) {
                $result['error'] = $error;
                return $result;
            }
    
            $headers   = [];
            $body      = '';
            $truncated = false;
    
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => false, // redirecionamentos tratados manualmente
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_USERAGENT      => USER_AGENT,
                CURLOPT_ENCODING       => '',
                // Fixa o IP validado, evitando DNS rebinding entre a checagem e a conexão
                CURLOPT_RESOLVE        => [$parts['host'] . ':' . $port . ':' . $ip],
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
                    $pos = strpos($line, ':');
                    if ($pos !== false) {
                        $name = strtolower(trim(substr($line, 0, $pos)));
                        $value = trim(substr($line, $pos + 1));
                        $headers[$name] = isset($headers[$name]) ? $headers[$name] . ',' . $value : $value;
                    }
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$body, &$truncated) {
                    $body .= $chunk;
                    if (strlen($body) >= MAX_BODY_BYTES) {
                        $truncated = true;
                        return 0; // interrompe o download
                    }
                    return strlen($chunk);
                },
            ]);
            if ($method === 'HEAD') {
                curl_setopt($ch, CURLOPT_NOBODY, true);
            }
    
            curl_exec($ch);
            $errno = curl_errno($ch);
            $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err   = curl_error($ch);
    
            if ($errno !== 0 && !$truncated) {
                $result['error'] = 'Connection error: ' . $err;
                return $result;
            }
    
            $result['code']     = $code;
            $result['headers']  = $headers;
            $result['body']     = $body;
            $result['finalUrl'] = $url;
    
            // Redirecionamento: valida o próximo destino no próximo ciclo
            if ($code >= 300 && $code < 400 && !empty($headers['location'])) {
                $url = makeAbsoluteUrl($url, $headers['location']);
                continue;
            }
    
            return $result;
        }
    
        $result['code']  = 0;
        $result['error'] = 'Too many redirects';
        return $result;
    }
    
    // ---------------------------------------------------------------------------
    // HTML / robots
    // ---------------------------------------------------------------------------
    
    function loadDom($html) {
        $encoding = mb_detect_encoding($html, ['UTF-8', 'ISO-8859-1'], true) ?: 'UTF-8';
        if ($encoding !== 'UTF-8') {
            $html = mb_convert_encoding($html, 'UTF-8', $encoding);
        }
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        return $dom;
    }
    
    // Diretivas da meta tag robots + cabeçalho X-Robots-Tag
    function getRobotsDirectives(DOMDocument $dom, array $headers) {
        $directives = [];
    
        foreach ($dom->getElementsByTagName('meta') as $meta) {
            if (strtolower($meta->getAttribute('name')) === 'robots') {
                $directives = array_merge($directives, explode(',', strtolower($meta->getAttribute('content'))));
            }
        }
        if (!empty($headers['x-robots-tag'])) {
            $directives = array_merge($directives, explode(',', strtolower($headers['x-robots-tag'])));
        }
    
        return array_map('trim', $directives);
    }
    
    function extractLinks(DOMDocument $dom, $baseUrl) {
        $links = [];
        foreach ($dom->getElementsByTagName('a') as $a) {
            $href = trim($a->getAttribute('href'));
            if ($href === '' || $href[0] === '#') {
                continue;
            }
            if (preg_match('#^(javascript|mailto|tel|sms|data):#i', $href)) {
                continue;
            }
            $absolute = normalizeUrl(makeAbsoluteUrl($baseUrl, $href));
            $scheme = strtolower((string)parse_url($absolute, PHP_URL_SCHEME));
            if ($scheme === 'http' || $scheme === 'https') {
                $links[$absolute] = true;
            }
        }
        return array_keys($links);
    }
    
    // Baixa e interpreta o robots.txt (null se não existir)
    function getRobotsContent($siteUrl) {
        $res = fetchUrl(rtrim($siteUrl, '/') . '/robots.txt');
        return ($res['code'] === 200 && $res['body'] !== '') ? new Robots($res['body']) : null;
    }
    
    // ---------------------------------------------------------------------------
    // Rastreador (busca em largura, sem recursão)
    // ---------------------------------------------------------------------------
    
    function crawlWebsite($startUrl, $domain, $robots) {
        $wrongUrls = [];
        $visited   = [];
        $queue     = [[normalizeUrl($startUrl), 1, null]]; // [url, profundidade, página de origem]
        $pages     = 0;
        $deadline  = time() + MAX_SECONDS;
    
        while ($queue) {
            if ($pages >= MAX_PAGES || time() > $deadline) {
                break;
            }
    
            [$url, $depth, $source] = array_shift($queue);
            if (isset($visited[$url])) {
                continue;
            }
            $visited[$url] = true;
    
            $host     = parse_url($url, PHP_URL_HOST);
            $internal = $host && isSameHost($host, $domain);
    
            // Respeita o robots.txt antes de visitar URLs internas
            if ($internal && $robots !== null && !$robots->isAllowed($url, '*')) {
                continue;
            }
    
            $pages++;
    
            // Links externos: só verifica o status (HEAD, com fallback para GET)
            if ($internal) {
                $res = fetchUrl($url, 'GET');
            } else {
                $res = fetchUrl($url, 'HEAD');
                if ($res['code'] === 0 || $res['code'] >= 400) {
                    $res = fetchUrl($url, 'GET');
                }
            }
    
            $code = $res['code'];
    
            if ($code === 0) {
                $wrongUrls[] = [
                    "URL"    => $url,
                    "Code"   => "N/A",
                    "Status" => $res['error'] ?? "Non-Existent Website",
                    "Source" => $source,
                ];
                continue;
            }
    
            if ($code >= 400) {
                $wrongUrls[] = [
                    "URL"    => $url,
                    "Code"   => $code,
                    "Status" => getHttpStatus($code),
                    "Source" => $source,
                ];
                continue;
            }
    
            // Só expande links de páginas HTML internas, dentro da profundidade permitida
            if (!$internal || $depth >= MAX_DEPTH || $code >= 300) {
                continue;
            }
            $finalHost = parse_url($res['finalUrl'], PHP_URL_HOST);
            if (!$finalHost || !isSameHost($finalHost, $domain)) {
                continue;
            }
            $contentType = strtolower($res['headers']['content-type'] ?? '');
            if ($contentType !== '' && strpos($contentType, 'html') === false) {
                continue;
            }
            if ($res['body'] === '') {
                continue;
            }
    
            $dom        = loadDom($res['body']);
            $directives = getRobotsDirectives($dom, $res['headers']);
            if (in_array('nofollow', $directives, true) || in_array('none', $directives, true)) {
                continue;
            }
    
            foreach (extractLinks($dom, $res['finalUrl']) as $link) {
                if (!isset($visited[$link])) {
                    $queue[] = [$link, $depth + 1, $url];
                }
            }
        }
    
        return $wrongUrls;
    }
    
    // Descrição textual do código HTTP
    function getHttpStatus($code) {
        $statuses = [
            400 => "Bad Request",
            401 => "Unauthorized",
            403 => "Forbidden",
            404 => "Not Found",
            405 => "Method Not Allowed",
            409 => "Conflict",
            410 => "Gone",
            429 => "Too Many Requests",
            500 => "Internal Server Error",
            501 => "Not Implemented",
            502 => "Bad Gateway",
            503 => "Service Unavailable",
            504 => "Gateway Timeout",
            505 => "HTTP Version Not Supported",
        ];
        return $statuses[$code] ?? "N/A";
    }
    
    // ---------------------------------------------------------------------------
    // Entrada
    // ---------------------------------------------------------------------------
    
    function jsonOut($payload, $status = 200) {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        jsonOut(["error" => "Método inválido (use POST)"], 405);
    }
    
    set_time_limit(MAX_SECONDS + 30);
    
    $data = json_decode(file_get_contents('php://input'), true);
    $site = trim($data['site'] ?? '');
    
    if ($site === '') {
        jsonOut(["error" => "URL Vazia - Insira uma URL válida (ex.: https://www.seusite.com) para realizar o rastreio!"]);
    }
    
    // Aceita "www.seusite.com" sem esquema
    if (!preg_match('#^https?://#i', $site)) {
        $site = 'https://' . $site;
    }
    
    $parts = parse_url($site);
    if (!filter_var($site, FILTER_VALIDATE_URL) || empty($parts['host'])) {
        jsonOut(["error" => "Insira uma URL válida (ex.: https://www.seusite.com)!"]);
    }
    
    // Mantém apenas esquema://host[:porta]
    $origin = strtolower($parts['scheme']) . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    $domain = $parts['host'];
    
    // Bloqueia destinos internos já na entrada
    [, $ipError] = resolveSafeIp($domain);
    if ($ipError === 'Blocked address') {
        jsonOut(["error" => "Endereço não permitido."]);
    }
    
    $robots = getRobotsContent($origin);
    jsonOut(crawlWebsite($origin, $domain, $robots));
?>