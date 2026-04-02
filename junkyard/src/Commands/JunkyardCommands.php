<?php

namespace Drupal\junkyard\Commands;

use Drush\Commands\DrushCommands;
use Drupal\junkyard\Service\JunkyardGenerator;

class JunkyardCommands extends DrushCommands {

  protected JunkyardGenerator $generator;

  public function __construct(JunkyardGenerator $generator) {
    parent::__construct();
    $this->generator = $generator;
  }

  /**
   * @command junkyard:generate
   */
  public function generate($entityTypeId, $bundle, $count = 10) {
    $created = $this->generator->generate($entityTypeId, $bundle, (int) $count);
    $this->output()->writeln("Created {$created} entities.");
  }

  /**
   * Clean up junkyard content.
   *
   * @command junkyard:cleanup
   */
  public function cleanup(string $entityType = 'node'): void {

    $etm = \Drupal::entityTypeManager();
    $storage = $etm->getStorage($entityType);

    // Find junk content
    $ids = $storage->getQuery()
                   ->accessCheck(FALSE)
                   ->condition('body.value', 'JUNK GENERATED', 'CONTAINS')
                   ->execute();

    if (!$ids) {
      $this->output()->writeln("No junk content found.");
      return;
    }

    $entities = $storage->loadMultiple($ids);

    $mediaIds = [];
    $fileIds = [];

    // FIX: iterate over entities properly
    foreach ($entities as $entity) {

      foreach ($entity->getFields() as $field) {

        $definition = $field->getFieldDefinition();
        $type = $definition->getType();

        foreach ($field as $item) {

          // IMAGE FIELD (file-based)
          if ($type === 'image' && isset($item->target_id)) {
            $fileIds[] = $item->target_id;
            continue;
          }

          // ENTITY REFERENCE (media or file)
          if (isset($item->target_id)) {

            $media = $etm->getStorage('media')->load($item->target_id);

            if ($media) {
              $mediaIds[] = $media->id();

              foreach ($media->getFields() as $mfield) {
                foreach ($mfield as $mitem) {
                  if (isset($mitem->target_id)) {
                    $fileIds[] = $mitem->target_id;
                  }
                }
              }
              continue;
            }

            $file = $etm->getStorage('file')->load($item->target_id);

            if ($file) {
              $fileIds[] = $file->id();
            }
          }
        }
      }
    }

    // Delete content
    $storage->delete($entities);
    $this->output()->writeln("Deleted content: " . count($ids));

    // Delete media
    if ($mediaIds) {
      $mediaStorage = $etm->getStorage('media');
      $media = $mediaStorage->loadMultiple(array_unique($mediaIds));
      $mediaStorage->delete($media);
      $this->output()->writeln("Deleted media: " . count($media));
    }

    // Delete files + disk cleanup
    if ($fileIds) {
      $fileStorage = $etm->getStorage('file');
      $files = $fileStorage->loadMultiple(array_unique($fileIds));

      foreach ($files as $file) {
        $uri = $file->getFileUri();
        $file->delete();

        $real = \Drupal::service('file_system')->realpath($uri);
        if ($real && file_exists($real)) {
          unlink($real);
        }
      }

      $this->output()->writeln("Deleted files: " . count($files));
    }
  }
}
