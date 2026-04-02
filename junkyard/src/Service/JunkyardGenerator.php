<?php

namespace Drupal\junkyard\Service;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\media\Entity\Media;
use Faker\Factory;
use Faker\Generator;

class JunkyardGenerator {

  protected EntityTypeManagerInterface $entityTypeManager;
  protected EntityFieldManagerInterface $entityFieldManager;
  protected Generator $faker;

  public function __construct(
    EntityTypeManagerInterface $entityTypeManager,
    EntityFieldManagerInterface $entityFieldManager
  ) {
    $this->entityTypeManager = $entityTypeManager;
    $this->entityFieldManager = $entityFieldManager;
    $this->faker = Factory::create();
  }

  public function generate(string $entityTypeId, string $bundle, int $count = 10): int {
    $storage = $this->entityTypeManager->getStorage($entityTypeId);
    $entityType = $this->entityTypeManager->getDefinition($entityTypeId);

    if (!$entityType->entityClassImplements(ContentEntityInterface::class)) {
      throw new \InvalidArgumentException("Not a content entity.");
    }

    $created = 0;

    for ($i = 0; $i < $count; $i++) {
      $values = $this->buildEntityValues($entityTypeId, $bundle);
      $entity = $storage->create($values);
      $entity->save();
      $created++;
    }

    return $created;
  }

  protected function buildEntityValues(string $entityTypeId, string $bundle): array {
    $definitions = $this->entityFieldManager->getFieldDefinitions($entityTypeId, $bundle);
    $values = [];

    $entityType = $this->entityTypeManager->getDefinition($entityTypeId);

    // Bundle
    if ($bundleKey = $entityType->getKey('bundle')) {
      $values[$bundleKey] = $bundle;
    }

    // Published
    if (isset($definitions['status'])) {
      $values['status'] = 1;
    }

    // Owner = admin
    $ownerKey = $entityType->getKey('owner');
    if ($ownerKey && isset($definitions[$ownerKey])) {
      $values[$ownerKey] = [['target_id' => 1]];
    }

    foreach ($definitions as $fieldName => $definition) {

      if ($this->shouldSkipField($fieldName, $definition)) {
        continue;
      }

      $generated = $this->generateFieldValue($fieldName, $definition);

      if ($generated !== NULL) {
        $values[$fieldName] = $generated;
      }
    }

    return $values;
  }

  protected function shouldSkipField(string $fieldName, FieldDefinitionInterface $definition): bool {

    if ($definition->isComputed() || $definition->isReadOnly()) {
      return TRUE;
    }

    $entityTypeId = $definition->getFieldStorageDefinition()->getTargetEntityTypeId();
    $entityType = $this->entityTypeManager->getDefinition($entityTypeId);
    $ownerKey = $entityType->getKey('owner');

    if ($fieldName === $ownerKey) {
      return TRUE;
    }

    return in_array($fieldName, [
      'id','nid','vid','uuid','revision_id','langcode','default_langcode'
    ], TRUE);
  }

  protected function generateFieldValue(string $fieldName, FieldDefinitionInterface $definition): mixed {

    $type = $definition->getType();

    // BODY
    if (in_array($fieldName, ['body', 'description'], TRUE)) {
      return [
        'value' => $this->faker->paragraphs(random_int(3, 8), TRUE)
          . "\n\n<h2>JUNK GENERATED</h2>",
        'format' => 'basic_html',
        'summary' => $this->faker->sentence(12),
      ];
    }

    // IMAGE FIELD (default Article)
    if ($type === 'image') {
      return $this->generateImageFile();
    }

    // MEDIA FIELD
    if ($type === 'entity_reference' && $definition->getSetting('target_type') === 'media') {
      return $this->generateImageMedia();
    }

    return match ($type) {

      'string', 'string_long' => [
        'value' => $this->faker->sentence()
      ],

      'text', 'text_long', 'text_with_summary' => [
        'value' => implode("\n\n", $this->faker->paragraphs(3)),
        'format' => 'basic_html',
        'summary' => $this->faker->sentence(10),
      ],

      'integer' => ['value' => random_int(0, 1000)],
      'boolean' => ['value' => random_int(0, 1)],
      'email' => ['value' => $this->faker->email()],

      'link' => [
        'uri' => $this->faker->url(),
        'title' => $this->faker->words(3, TRUE)
      ],

      'entity_reference' => $this->generateEntityReference($definition),

      default => NULL,
    };
  }

  protected function generateEntityReference(FieldDefinitionInterface $definition): ?array {
    $targetType = $definition->getSetting('target_type');
    if (!$targetType) return NULL;

    $storage = $this->entityTypeManager->getStorage($targetType);
    $ids = $storage->getQuery()->accessCheck(FALSE)->range(0, 50)->execute();

    if (!$ids) return NULL;

    return [['target_id' => $ids[array_rand($ids)]]];
  }

  protected function generateImageFile(): array {

    $directory = 'public://junkyard';

    \Drupal::service('file_system')->prepareDirectory(
      $directory,
      FileSystemInterface::CREATE_DIRECTORY
    );

    $filename = $directory . '/' . uniqid('junk_', TRUE) . '.png';

    $realPath = \Drupal::service('file_system')->realpath($directory);
    $fullPath = $realPath . '/' . basename($filename);

    // Create image
    $image = imagecreatetruecolor(400, 300);
    $bg = imagecolorallocate($image, random_int(0,255), random_int(0,255), random_int(0,255));
    imagefill($image, 0, 0, $bg);

    imagepng($image, $fullPath);
    imagedestroy($image);

    $file = File::create(['uri' => $filename]);
    $file->setPermanent();
    $file->save();

    return [[
              'target_id' => $file->id(),
              'alt' => $this->faker->sentence(6),
            ]];
  }

  protected function generateImageMedia(): ?array {

    $bundleInfo = \Drupal::service('entity_type.bundle.info')->getBundleInfo('media');

    $imageBundle = NULL;

    foreach ($bundleInfo as $bundle => $info) {
      if (str_contains($bundle, 'image')) {
        $imageBundle = $bundle;
        break;
      }
    }

    if (!$imageBundle) return NULL;

    $fileData = $this->generateImageFile();
    $fileId = $fileData[0]['target_id'];

    $fieldDefs = $this->entityFieldManager->getFieldDefinitions('media', $imageBundle);

    $imageField = NULL;
    foreach ($fieldDefs as $fieldName => $fieldDef) {
      if ($fieldDef->getType() === 'image') {
        $imageField = $fieldName;
        break;
      }
    }

    if (!$imageField) return NULL;

    $media = Media::create([
                             'bundle' => $imageBundle,
                             'name' => 'Junk image',
                             $imageField => [
                               'target_id' => $fileId,
                               'alt' => $this->faker->sentence(6),
                             ],
                             'status' => 1,
                           ]);

    $media->save();

    return [['target_id' => $media->id()]];
  }
}
