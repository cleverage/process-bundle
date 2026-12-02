<?php

declare(strict_types=1);

/*
 * This file is part of the CleverAge/ProcessBundle package.
 *
 * Copyright (c) Clever-Age
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace CleverAge\ProcessBundle\Task\File;

use CleverAge\ProcessBundle\Exception\LogicException;
use CleverAge\ProcessBundle\Exception\UnexpectedValueException;
use CleverAge\ProcessBundle\Model\FlushableTaskInterface;
use CleverAge\ProcessBundle\Model\ProcessState;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Browse a folder with the path as an input and iterate each file for output.
 */
final class InputFolderBrowserTask extends FolderBrowserTask implements FlushableTaskInterface
{
    protected ?string $folderPath = null;

    public function flush(ProcessState $state): void
    {
        $this->folderPath = null;
        $state->setSkipped(true);
    }

    #[\Override]
    public function next(ProcessState $state): bool
    {
        $hasNext = parent::next($state);
        if (!$hasNext) {
            // Release the folder path to allow the following input to browse another folder
            $this->folderPath = null;
        }

        return $hasNext;
    }

    #[\Override]
    public function initialize(ProcessState $state): void
    {
        parent::getOptions($state);
    }

    #[\Override]
    protected function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->remove(['folder_path']);

        $resolver->setDefaults([
            'base_path' => '',
        ]);
        $resolver->setAllowedTypes('base_path', ['string']);
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function getOptions(ProcessState $state): array
    {
        $options = parent::getOptions($state);
        if ($state->getInput()) {
            // As input_csv_reader: a non-empty base path is followed by a single separator
            $basePath = (string) $options['base_path'];
            if ('' !== $basePath) {
                $basePath = rtrim($basePath, '/').'/';
            }
            $folderPath = $basePath.$state->getInput();
            if ($this->folderPath && $folderPath !== $this->folderPath) {
                throw new LogicException("Folder path '{$folderPath}' already initialized with a different value {$this->folderPath}");
            }
            $this->folderPath = $folderPath;
        }

        if (null === $this->folderPath) {
            throw new UnexpectedValueException('No folder path given as input');
        }
        if (!is_dir($this->folderPath)) {
            throw new InvalidConfigurationException("Folder path does not exists or is not a folder: '{$this->folderPath}'");
        }
        if (!is_readable($this->folderPath)) {
            throw new InvalidConfigurationException("Folder path is not readable: '{$this->folderPath}'");
        }
        $options['folder_path'] = $this->folderPath;

        return $options;
    }
}
