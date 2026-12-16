<?php

register_shutdown_function(static function (): void {
    $peakMemory = memory_get_peak_usage(true) / 1024 / 1024;

    fwrite(
        STDERR,
        sprintf("PHP peak memory usage: %.2f MB\n", $peakMemory)
    );
});