<?php

// Stops if the Docker image is older than the code needs, see docs/docker.md.
// It belongs to the code and not to the image, because old images know nothing about it.
// CONTAINER_MODE is set by the images, installations without Docker are not checked.
(function () {
    if (getenv('CONTAINER_MODE') === false) {
        return;
    }

    $image = '/etc/runtime-version';
    $needed = trim(file_get_contents(__DIR__.'/runtime-version'));
    $current = is_file($image) ? trim(file_get_contents($image)) : '';

    if (version_compare($current ?: '0', $needed, '<')) {
        fwrite(STDERR, '[runtime] Das Docker-Image ist zu alt: Runtime '.($current ?: 'ohne Nummer').", nötig ist mindestens $needed.\n"
            ."[runtime] Bitte \"docker compose pull\" ausführen. Steht in .env ein IMAGE_TAG, zeigt er vielleicht auf ein altes Image.\n");
        exit(1);
    }
})();
