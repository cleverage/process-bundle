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
use CleverAge\ProcessBundle\Model\AbstractConfigurableTask;
use CleverAge\ProcessBundle\Model\IterableTaskInterface;
use CleverAge\ProcessBundle\Model\ProcessState;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Reads a file line by line and outputs each line.
 */
class LineReaderTask extends AbstractConfigurableTask implements IterableTaskInterface
{
    protected ?\SplFileObject $file = null;

    public function execute(ProcessState $state): void
    {
        $options = $this->getOptions($state);
        $filePath = $options['file_path'];

        if ($this->file instanceof \SplFileObject
            && $this->file->getPathname() !== $filePath) {
            $this->file = null;
        }

        if (!$this->file instanceof \SplFileObject) {
            if (!file_exists($filePath)) {
                throw new UnexpectedValueException("File does not exist: '{$filePath}'");
            }

            if (!is_readable($filePath)) {
                throw new UnexpectedValueException("File is not readable: '{$filePath}'");
            }

            $this->file = new \SplFileObject($filePath);
            $this->file->setFlags(\SplFileObject::READ_AHEAD | \SplFileObject::SKIP_EMPTY);
            $this->file->rewind();
        }

        $state->setOutput($this->file->current());
        $this->file->next();
    }

    public function next(ProcessState $state): bool
    {
        if (!$this->file instanceof \SplFileObject) {
            throw new LogicException('No File initialized');
        }

        // Not eof(): with READ_AHEAD, the end of the file is reached when the last line is read, before it is emitted
        $endOfFile = !$this->file->valid();
        if ($endOfFile) {
            // Release the file to allow the following iteration to read it again
            $this->file = null;
        }

        return !$endOfFile;
    }

    protected function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['file_path']);
        $resolver->setAllowedTypes('file_path', ['string']);
    }
}
