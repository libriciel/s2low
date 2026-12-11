<?php

namespace S2lowLegacy\Class;

class TGZExtractor
{
    private $tmpFolder;

    public function __construct($tmpFolder)
    {
        $this->tmpFolder = $tmpFolder;
    }

    public function extract($archivePath, $name)
    {
        $archivePathEscaped = escapeshellarg($archivePath);
        $nameEscaped = escapeshellarg($name);
        $tmpFolderEscaped = escapeshellarg($this->tmpFolder);

        // "--" stops option parsing: a member name starting with "-" must not be read as a tar option
        $command = "tar xvzf $archivePathEscaped --directory $tmpFolderEscaped -- $nameEscaped";
        $status = exec($command);
        if (! $status) {
            return false;
        }
        return true;
    }
}
