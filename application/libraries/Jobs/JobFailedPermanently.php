<?php

/**
 * Thrown by a job handler when running the job again cannot help (for example the
 * uploaded file cannot be read): the worker marks the job failed without retrying.
 */
class JobFailedPermanently extends Exception
{
}
