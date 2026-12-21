<?php

namespace App\Support\Media;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Just enough of S3 to keep pictures there: save a file, delete one, and check the settings work.
 * S3 is plain HTTPS with each request signed (AWS Signature Version 4), so Laravel's HTTP client does
 * it and the site needs no AWS SDK. Works with Amazon S3 and S3-compatible services that take an
 * endpoint (Cloudflare R2, DigitalOcean Spaces, Wasabi, Backblaze B2).
 */
class S3Client
{
    /** @param  array{key?: ?string, secret?: ?string, region?: ?string, bucket?: ?string, endpoint?: ?string, url?: ?string}  $config */
    public function __construct(private array $config) {}

    public static function fromConfig(): self
    {
        return new self((array) config('media.s3'));
    }

    /** Has what it needs to sign a request. */
    public function ready(): bool
    {
        return filled($this->config['key'] ?? null) && filled($this->config['secret'] ?? null) && filled($this->config['bucket'] ?? null);
    }

    public function put(string $key, string $body, string $type): void
    {
        // Every name is new (a random part), so browsers and CDNs can keep a copy for good.
        $this->send('PUT', $key, $body, ['content-type' => $type, 'cache-control' => 'public, max-age=31536000, immutable'])->throw();
    }

    /** S3 answers the same whether or not the file was there. */
    public function delete(string $key): void
    {
        $this->send('DELETE', $key)->throw();
    }

    /** The web address a saved file is opened from: the public address if one is set, else the bucket's own. */
    public function url(string $key): string
    {
        $base = rtrim((string) ($this->config['url'] ?? ''), '/');

        return ($base !== '' ? $base : $this->bucketUrl()).'/'.$this->encode($key);
    }

    /** The file's name in the bucket, for an address this bucket gave out; null for any other address. */
    public function keyFor(string $url): ?string
    {
        $base = $this->url('');

        return Str::startsWith($url, $base) ? rawurldecode(Str::after($url, $base)) : null;
    }

    /**
     * Saves a small file, opens it from the web like a visitor would, then deletes it.
     * Returns null when all three work, or what went wrong in words an admin can act on.
     */
    public function check(string $folder): ?string
    {
        if (! $this->ready()) {
            return 'Fill in the access key, secret key and bucket.';
        }

        $key = trim($folder, '/').'/connection-check-'.Str::lower(Str::random(10)).'.txt';

        try {
            $this->put($key, 'ok', 'text/plain');
        } catch (RequestException $e) {
            return 'S3 refused the upload: '.$this->reason($e->response).'.';
        } catch (ConnectionException) {
            return 'The site couldn’t reach '.parse_url($this->bucketUrl(), PHP_URL_HOST).'. Check the region or endpoint.';
        }

        $read = rescue(fn () => Http::timeout(15)->get($this->url($key)), null, report: false);
        rescue(fn () => $this->delete($key), report: false);

        if (! $read?->successful()) {
            return 'Uploading works, but visitors can’t open the files ('.($read ? 'the address answered '.$read->status() : 'the address didn’t answer').'). '
                .'Allow public reading on the bucket, or fill in the public address it’s served from.';
        }

        return null;
    }

    /** Amazon's own address for the bucket, or the endpoint's for other services (bucket after the host). */
    private function bucketUrl(): string
    {
        $bucket = (string) ($this->config['bucket'] ?? '');
        $endpoint = rtrim((string) ($this->config['endpoint'] ?? ''), '/');
        if ($endpoint !== '') {
            return (Str::startsWith($endpoint, ['http://', 'https://']) ? $endpoint : 'https://'.$endpoint).'/'.$bucket;
        }

        // A bucket with dots in its name doesn't match Amazon's certificate as a subdomain.
        return str_contains($bucket, '.')
            ? 'https://s3.'.$this->region().'.amazonaws.com/'.$bucket
            : 'https://'.$bucket.'.s3.'.$this->region().'.amazonaws.com';
    }

    private function region(): string
    {
        return trim((string) ($this->config['region'] ?? '')) ?: 'us-east-1';
    }

    private function encode(string $key): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $key)));
    }

    /** Signs the request (AWS Signature Version 4, the payload hashed in full) and sends it. */
    private function send(string $method, string $key, string $body = '', array $headers = []): Response
    {
        $url = $this->bucketUrl().'/'.$this->encode($key);
        $parts = parse_url($url);
        $now = Carbon::now('UTC');
        [$stamp, $day] = [$now->format('Ymd\THis\Z'), $now->format('Ymd')];
        $payload = hash('sha256', $body);

        $headers = array_change_key_case($headers) + [
            'host' => $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : ''),
            'x-amz-content-sha256' => $payload,
            'x-amz-date' => $stamp,
        ];
        ksort($headers);
        $signedHeaders = implode(';', array_keys($headers));
        $canonical = implode("\n", [
            $method,
            $parts['path'] ?? '/',
            '',
            collect($headers)->map(fn ($value, $name) => $name.':'.trim($value)."\n")->implode(''),
            $signedHeaders,
            $payload,
        ]);

        $scope = "{$day}/{$this->region()}/s3/aws4_request";
        $signingKey = hash_hmac('sha256', 'aws4_request', hash_hmac('sha256', 's3', hash_hmac('sha256', $this->region(), hash_hmac('sha256', $day, 'AWS4'.$this->config['secret'], true), true), true), true);
        $signature = hash_hmac('sha256', implode("\n", ['AWS4-HMAC-SHA256', $stamp, $scope, hash('sha256', $canonical)]), $signingKey);

        unset($headers['host']); // The HTTP client sets it from the address, the same value.
        $headers['authorization'] = "AWS4-HMAC-SHA256 Credential={$this->config['key']}/{$scope}, SignedHeaders={$signedHeaders}, Signature={$signature}";

        $request = Http::timeout(30)->withHeaders($headers);

        return $body === '' && $method !== 'PUT'
            ? $request->send($method, $url)
            : $request->withBody($body, $headers['content-type'] ?? 'application/octet-stream')->send($method, $url);
    }

    /** S3 explains a refusal in XML: <Code>AccessDenied</Code><Message>...</Message>. */
    private function reason(?Response $response): string
    {
        $xml = (string) $response?->body();
        preg_match('~<Code>(.*?)</Code>~s', $xml, $code);
        preg_match('~<Message>(.*?)</Message>~s', $xml, $message);

        return trim(($code[1] ?? 'error '.$response?->status()).(isset($message[1]) ? ' ('.html_entity_decode($message[1]).')' : ''));
    }
}
