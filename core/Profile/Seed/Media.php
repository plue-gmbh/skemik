<?php

declare(strict_types=1);

namespace Profile\Seed;

use Domain\Entity;
use Profile\Erasure;
use Profile\FieldDefinition;
use Profile\LocaleMode;
use Profile\Reach;
use Profile\TypeDefinition;

/* One library for every asset, its emitted `@type` derived from `encodingFormat`
   and never authored: an image is an `ImageObject`, a video a `VideoObject`, a
   sound an `AudioObject`, anything else a `MediaObject`. */
final readonly class Media
{
  /* What an upload may be, by the type it is stored as, and the extension its
     stored name gets; `mpeg` and `ogg` are sniffed as audio or video. Part of the
     profile and not a setting, so another entry is the conversation another
     `FieldKind` would be. An archive is never unpacked, so nothing inside it
     becomes a file here, and it is served as a download like every format that
     is not shown, the office six among them: `finfo` names each by its own type
     and never as the zip it is, and a macro-enabled file by its plain sibling's,
     which is the extension its download gets and under which Office runs no
     macro. Not here on purpose: HTML and XML, which a browser would run from
     the install's domain; what a phone records, `.mov` and HEIC, which browsers do
     not show; and Office's files before 2007, which run macros under their plain
     extension, each refused naming what to export or save as (`Admin\Intake`). */
  public const FORMATS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
    'image/avif' => 'avif', 'image/gif' => 'gif', 'image/svg+xml' => 'svg', 'image/vnd.microsoft.icon' => 'ico',
    'application/pdf' => 'pdf', 'video/mp4' => 'mp4', 'video/webm' => 'webm', 'audio/mpeg' => 'mp3',
    'video/mpeg' => 'mpeg', 'audio/ogg' => 'ogg', 'video/ogg' => 'ogv', 'audio/mp4' => 'm4a', 'audio/wav' => 'wav',
    'text/plain' => 'txt', 'text/csv' => 'csv', 'text/markdown' => 'md', 'text/vtt' => 'vtt',
    'text/calendar' => 'ics', 'text/vcard' => 'vcf', 'font/woff2' => 'woff2', 'font/woff' => 'woff',
    'font/ttf' => 'ttf', 'font/otf' => 'otf', 'application/zip' => 'zip', 'application/gzip' => 'gz',
    'application/json' => 'json',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    'application/vnd.oasis.opendocument.text' => 'odt', 'application/vnd.oasis.opendocument.spreadsheet' => 'ods',
    'application/vnd.oasis.opendocument.presentation' => 'odp'];

  /* The formats of `Profile\MediaKind::Archive`, the one kind no type's first half names. */
  public const ARCHIVES = ['application/zip', 'application/gzip'];

  /* The @type an asset leaves under, by the first half of its MIME type, and
     what `Claims` checks a property against. Any other record leaves as itself. */
  public const EMITTED = ['image' => 'ImageObject', 'video' => 'VideoObject', 'audio' => 'AudioObject'];

  public static function emittedType(Entity $entity): string
  {
    if ($entity->typeName() !== 'MediaObject') {
      return $entity->typeName();
    }
    $format = (string) $entity->props->string('encoding_format');

    return self::EMITTED[strtok($format, '/')] ?? 'MediaObject';
  }

  public function __construct(
    private Base $base = new Base(),
    private Fields $f = new Fields(),
    private ValueObjects $vo = new ValueObjects(),
  ) {}

  /** @return list<TypeDefinition> */
  public function types(): array
  {
    return [
      new TypeDefinition('MediaObject', Erasure::Purge, LocaleMode::Both, Reach::Public,
        $this->mediaObject(),
        [...$this->base->creativeWork(LocaleMode::Both), ...$this->base->thing()]),
    ];
  }

  /** @return list<FieldDefinition> */
  private function mediaObject(): array
  {
    $f = $this->f;

    return [
      $f->link('content_url', 'File address')->required(),
      $f->text('encoding_format', 'MIME type')->starter(),
      $f->text('content_size', 'File size'),
      $f->text('sha256', 'SHA-256'),
      /* Pixels, so no unit field: an amount carries `unitCode` only where an organisation can
         vary the unit, and an image's or a video's dimensions are counted in one thing. */
      $f->number('width', 'Width')->keyOf('QuantitativeValue', 'value', 'width'),
      $f->number('height', 'Height')->keyOf('QuantitativeValue', 'value', 'height'),
      $f->text('caption', 'Caption')->starter()->words(),
      $f->text('embedded_text_caption', 'Embedded caption')->words(),
      $f->boolean('representative_of_page', 'Represents the page'),
      $f->objects('exif_data', 'EXIF', 'PropertyValue'),
      $f->dateTime('upload_date', 'Uploaded')->starter(),
      $f->link('acquire_license_page', 'Licence page'),
      $f->text('credit_text', 'Credit')->starter()->words(),
      $f->duration('duration', 'Running time'),
      $f->longText('transcript', 'Transcript'),
      $f->text('video_quality', 'Video quality'),
      $f->text('video_frame_size', 'Frame size'),
      $f->text('bitrate', 'Bitrate'),
      /* Clip value objects, not edges — this type's own reading of hasPart. */
      $f->objects('has_part', 'Clips', 'Clip')->words(),
      $f->term('regions_allowed', 'Regions allowed', 'region')->repeatable(),
      $f->term('ineligible_region', 'Regions excluded', 'region')->repeatable(),
      $f->boolean('requires_subscription', 'Requires subscription'),
      /* An authored poster somebody chose and uploaded — the generated preview
         is derived, lives at a deterministic address, and is stored nowhere. */
      $f->image('thumbnail', 'Poster'),
      $f->refs('actor', 'Actor', 'Person'),
      $f->refs('director', 'Director', 'Person'),
      $f->refs('creator', 'Creator', 'Person', 'Organization'),
      $f->ref('production_company', 'Production company', 'Organization'),
    ];
  }
}
