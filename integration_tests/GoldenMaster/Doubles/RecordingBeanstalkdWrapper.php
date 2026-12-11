<?php

declare(strict_types=1);

namespace IntegrationTests\GoldenMaster\Doubles;

use LogicException;
use Pheanstalk\PheanstalkInterface;
use Psr\Log\NullLogger;
use S2lowLegacy\Class\BeanstalkdWrapper;

// Relève les travaux que la page met en file, sans serveur beanstalkd ; put() répond comme le scénario l'a déclaré.
final class RecordingBeanstalkdWrapper extends BeanstalkdWrapper
{
    public function __construct(private readonly ExternalCalls $calls, private readonly bool $acceptsJobs)
    {
        parent::__construct('', 0, new NullLogger());
    }

    public function put($queue_name, $data, $delay = PheanstalkInterface::DEFAULT_DELAY, $ttr = PheanstalkInterface::DEFAULT_TTR)
    {
        $this->calls->add("beanstalkd file $queue_name données " . ExternalCalls::json([$data]) . " délai $delay ttr $ttr"
            . ($this->acceptsJobs ? '' : ' (refusé par le double)'));

        return $this->acceptsJobs;
    }

    public function getQueue($queue_name)
    {
        throw new LogicException("Lecture de la file $queue_name non simulée par le golden master");
    }

    public function emptyQueue($queue_name)
    {
        $this->calls->add("beanstalkd vide la file $queue_name");

        return true;
    }
}
