<?php

namespace App\Library\Classes;
use App\Library\Traits\GenerateTrait;
use App\Library\Traits\ViewTriat;
use App\Services\Traits\v8\CreateTrait;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * This class used to generate, view Qr request
 */
class Qr
{
    use GenerateTrait, ViewTriat, CreateTrait;

    /**
     * library construct check for extension loaded in enviornment
     */
    public function __construct()
    {
        $this->check();     
    }

    /**
     * Checks that the required dependencies exist for the PhotoshopHelper to run. If any of the checks fail, an
     * exception is thrown.
     *
     * @codeCoverageIgnore
     */
    protected function check(): bool
    {
        if (!extension_loaded('imagick')) {
            throw new \Exception('Imagemagick extension has not been loaded/installed!');
        }
        return true;
    }

    /**
     * @param InputInterface $input
     * @param OutputInterface $output
     * @return void
     */
    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $output->writeln("<info>Checking if the required dependencies are installed...</info>");

        if ($this->checkImageMagick($output)) {
            $this->checkImageMagickFormats($output);
        }
        $this->checkPhpExtensions($output);
        $output->writeln("<info>Done!</info>");
    }

    /**
     * checkPhpExtensions - Checks if the required PHP extensions are installed.
     * @param OutputInterface $output
     * @return void
     */
    protected function checkPhpExtensions(OutputInterface $output)
    {
        $extensions = array('imagick', 'curl');
        foreach ($extensions as $extension) {
            if (!extension_loaded($extension)) {
                $output->writeln("<error>  - {$extension} extension doesn't appear to be loaded!</error>");
            } else {
                $version = phpversion($extension);
                $output->writeln(
                    "<info>  - {$extension} " . (empty($version) ? "" : "{$version} ") . "extension loaded.</info>"
                );
            }
        }
    }
}
