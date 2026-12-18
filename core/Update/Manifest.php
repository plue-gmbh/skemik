<?php

declare(strict_types=1);

namespace Update;

use Support\Fault;

/* What the release server says, read and nothing else: one version, the newest,
   so a fix on an older line is never offered and the comparison stays
   `version_compare` on the machine; whether it is a security release; the day it
   is installed from, a staged rollout being the manifest's field and never a
   clock in the install, which one that says `early` in `config.php` does not
   wait for, so a release meets a few installs first; and where the archive and
   its signature are, on the manifest's own server: the manifest is not signed,
   so one changed on the way names no other server to pull from, and the
   signature is checked only once the bytes lie in `staging/`. Its version is
   mailed before then, so it is three numbers or refused: no release is named
   otherwise, and a suffix of letters and dots would read as an address there. */
final readonly class Manifest
{
  private const VERSION = '/^\d{1,5}\.\d{1,5}\.\d{1,5}$/D';

  public function __construct(
    public string $version,
    public bool $security,
    public ?string $notBefore,
    public string $archive,
    public string $signature,
  ) {}

  /** @param array<string, mixed> $decoded */
  public static function read(array $decoded, string $address): self
  {
    foreach (['version', 'archive', 'signature'] as $key) {
      if (!is_string($decoded[$key] ?? null) || $decoded[$key] === '') {
        throw UpdateRefused::because(Fault::Manifest, $key);
      }
    }
    $notBefore = $decoded['not_before'] ?? null;
    if ($notBefore !== null && (!is_string($notBefore) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $notBefore) !== 1)) {
      throw UpdateRefused::because(Fault::Manifest, 'not_before');
    }

    return new self(self::numbered((string) $decoded['version']), (bool) ($decoded['security'] ?? false), $notBefore,
      self::onServer((string) $decoded['archive'], 'archive', $address),
      self::onServer((string) $decoded['signature'], 'signature', $address));
  }

  /** @psalm-taint-escape input three numbers by the pattern, or refused: no line break, markup or address */
  private static function numbered(string $version): string
  {
    if (preg_match(self::VERSION, $version) !== 1) {
      throw UpdateRefused::because(Fault::Manifest, 'version');
    }

    return $version;
  }

  /** @psalm-taint-escape ssrf an address on the manifest's own server, so a manifest changed on the way names
      no other server to pull from */
  private static function onServer(string $url, string $key, string $address): string
  {
    if (self::origin($url) !== self::origin($address)) {
      throw UpdateRefused::because(Fault::Manifest, $key);
    }

    return $url;
  }

  private static function origin(string $url): string
  {
    $parts = parse_url($url) ?: [];

    return strtolower(($parts['scheme'] ?? '') . '://' . ($parts['host'] ?? '') . ':' . ($parts['port'] ?? ''));
  }

  /* Newer than what runs, and not told to wait past today, which an install
     taking releases early is never told. */
  public function offered(string $running, string $today, bool $early): bool
  {
    return version_compare($this->version, $running, '>')
      && ($early || $this->notBefore === null || $this->notBefore <= $today);
  }
}
