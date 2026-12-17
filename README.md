# SEO Spider (API)

## O que é o SEO Spider?

O **SEO Spider** é uma API pública, de código-aberto, que tem por finalidade rastrear links quebrados em websites, de forma a contribuir para um bom SEO Score das páginas e para uma melhor experiência dos visitantes da web.

## O que são links quebrados?

Links quebrados são links que são disponibilizados aos usuários de um site, porém que não funcionam, retornando erros como o **404 (página não encontrada)** e o **403 (acesso proibido)**.

Estes links, além de causarem frustração nos usuários, diminuem o SEO Score da página, impedindo que o site apareça nos primeiros resultados de motores de busca como o Google.

## Exemplos de erros retornados por links quebrados

* **404 (página não encontrada)** — Indica que uma página/recurso não existe no site.
* **403 (acesso proibido)** — Indica que o acesso a uma determinada página não é permitido (logo, não tem motivo para esse link estar sendo disponibilizado).
* **500 (erro interno no servidor)** — Indica que a página não está disponível devido a um erro interno no servidor. Muitas vezes é causado por erros no código do back-end do site/app web (erros no código PHP, por exemplo).

## O que é o SEO Score?

O **SEO Score** é uma pontuação de 0 a 100 que mede o nível de otimização de uma página para os motores de busca, como o Google e o Bing.

Quanto mais otimizada for uma página, maiores são as chances de ela aparecer nos primeiros resultados de busca, fazendo com que atraia mais visitantes e saia na frente de páginas concorrentes.

## O link é como um cartaz de produto

Se você é dono de um site, deve pensar nos links que você disponibiliza aos usuários como se fossem cartazes para um produto.

Se o link está disponível para clique, o conteúdo para o qual ele aponta também deve estar disponível para acesso.

Um link quebrado é como se fosse um cartaz apontando para um produto que não está disponível na loja — algo frustrante para os visitantes da sua página, que são equivalentes aos clientes da loja.

## Como usar? — exemplos com código

### Python

```python
import requests

response = requests.post(
    'https://seo-spider.codedev-tech.com.br/v2/link-checker/', # URL da API
    headers={'Accept': 'application/json'}, # Cabeçalho
    json={
        'site': 'https://www.utorrent.com/' # site alvo
    }
)

# Respostas (Link, Código HTTP retornado e Status da resposta)
for item in response.json():
    print(item)
```

### Node.js
```javascript
process.env.NODE_TLS_REJECT_UNAUTHORIZED = '0';

async function getUrls(){
    const response = await fetch(
        'https://seo-spider.codedev-tech.com.br/v2/link-checker/',
        {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                site: 'https://www.utorrent.com/'
            })
        }
    );

    const data = await response.json();

    // Respostas (Link, Código HTTP retornado e Status da resposta)
    for (const item of data) {
        console.log(item);
    }
}

getUrls();
```

### PHP
```php
<?php
    $ch = curl_init();
	curl_setopt_array($ch, [
        CURLOPT_URL => 'https://seo-spider.codedev-tech.com.br/v2/link-checker/',
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json'
        ],
        CURLOPT_POSTFIELDS => json_encode([
            'site' => 'https://www.utorrent.com/'
        ]),
        CURLOPT_RETURNTRANSFER => true
    ]);
	$response = curl_exec($ch);
	curl_close($ch);
	
    // Respostas (Link, Código HTTP retornado e Status da resposta)
    $results = json_decode($response, true);
    foreach ($results as $result) {
        echo 'URL: ' . $item['URL'] . '<br>';
        echo 'Código HTTP: ' . $item['Code'] . '<br>';
        echo 'Status: ' . $item['Status'] . '<br>';
        echo '<hr>';
    }
?>
```

### Java
```java
import java.net.URI;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;

public class Api{
    public static void main(String[] args){
        try{
            HttpClient client = HttpClient.newHttpClient();
            HttpRequest request = HttpRequest.newBuilder()
                    .uri(URI.create(
                            "https://seo-spider.codedev-tech.com.br/v2/link-checker/"
                    ))
                    .header("Accept", "application/json")
                    .header("Content-Type", "application/json")
                    .POST(HttpRequest.BodyPublishers.ofString("{\"site\": \"https://www.utorrent.com/\"}"))
                    .build();

            HttpResponse<String> response = client.send(
                    request,
                    HttpResponse.BodyHandlers.ofString()
            );

            // Respostas (Link, Código HTTP retornado e Status da resposta)
            String[] results = (response.body().replace("[", "").replace("]", "").replace("{", "")).split("},");
            for(String result: results){
                System.out.println(result);
            }
        } catch (Exception e) {
            e.printStackTrace();
        }
    }
}
```

## Respostas
### Código 200 (site sem links quebrados)
Caso nada seja retornado, é porque não há a presença de nenhum link quebrado no site.

### Código 200 (site com links quebrados)
Caso haja links quebrados no site, o SEO Spider retornará uma lista com todos os links quebrados detectados. Cada item da lista possui uma estrutura JSON que contém as seguintes informações:
* **URL** --> URL do link com defeito
* **Resposta HTTP** --> Resposta retornada pelo link (ex.: 400, 403, 404,  500, ...)
* **Status** --> Status da resposta HTTP (ex.: Bad Request, Forbidden, Not Found, Internal Server Error, ...) 
* **Fonte** --> Página onde o link quebrado foi encontrado

#### Exemplo de resposta
```json
{
	[
		{
			'URL': 'https://siteteste.com/images',
			'Code': 404,
			'Status': 'Not Found',
			'Source': 'https://siteteste.com/'
		},
		{
			'URL': 'https://parceiro.com/',
			'Code': 404,
			'Status': 'Not Found',
			'Source': 'https://siteteste.com/parceiros'
		},
		{
			'URL': 'https://siteteste.com/admin',
			'Code': 403,
			'Status': 'Forbidden',
			'Source': 'https://siteteste.com/produtos/listar-produtos'
		}
	]
}
```

### Código 405 (método inválido)
```json
{
	'error': 'Método inválido (use POST)'
}
```

### Códigos HTTP e Status
* **400** --> Bad Request
* **401** --> Unauthorized
* **403** --> Forbidden
* **404** --> Not Found
* **405** --> Method Not Allowed
* **409** --> Conflict
* **410** --> Gone
* **429** --> Too Many Requests
* **500** --> Internal Server Error
* **501** --> Not Implemented
* **502** --> Bad Gateway
* **503** --> Service Unavailable
* **504** --> Gateway Timeout
* **505** --> HTTP Version Not Supported
* **N/A** --> Non-Existent Website

## Stacks
* PHP

## Atenção!!!
O SEO Spider respeita configurações de arquivos robots.txt e de metatags robots, rastreando e acessando apenas páginas permitidas pelo dono do site.

