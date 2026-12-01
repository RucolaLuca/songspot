window.openImportModal = function () {
    document.getElementById('importModal')?.classList.add('active');
};

window.closeImportModal = function () {
    document.getElementById('importModal')?.classList.remove('active');
};

window.searchPlaylists = function () {
    const search = document.getElementById('playlistSearch')?.value.toLowerCase() ?? '';

    document.querySelectorAll('.playlist-card').forEach(card => {
        const name = card.querySelector('.playlist-info a')?.textContent.toLowerCase() ?? '';
        card.style.display = name.includes(search) ? '' : 'none';
    });
};

let sharedAudioContext;

function updateRangeProgress(slider) {
    const minimum = Number(slider.min || 0);
    const maximum = Number(slider.max || 100);
    const range = maximum - minimum;
    const progress = range > 0
        ? ((Number(slider.value) - minimum) / range) * 100
        : 0;

    slider.style.setProperty('--range-progress', `${progress}%`);
}

document.querySelectorAll('input[type="range"]').forEach(slider => {
    updateRangeProgress(slider);
    slider.addEventListener('input', () => updateRangeProgress(slider));
});

function cropWhiteCoverMargins(image) {
    if (!image.complete) {
        image.addEventListener('load', () => cropWhiteCoverMargins(image), { once: true });
        return;
    }

    if (!image.naturalWidth || !image.naturalHeight) {
        return;
    }

    const canvas = document.createElement('canvas');
    canvas.width = image.naturalWidth;
    canvas.height = image.naturalHeight;

    const context = canvas.getContext('2d');

    if (!context) {
        return;
    }

    context.drawImage(image, 0, 0);

    const { data, width, height } = context.getImageData(0, 0, canvas.width, canvas.height);
    const isWhiteRow = row => {
        let whitePixels = 0;

        for (let column = 0; column < width; column++) {
            const pixel = (row * width + column) * 4;

            if (
                data[pixel] > 245
                && data[pixel + 1] > 245
                && data[pixel + 2] > 245
                && data[pixel + 3] > 245
            ) {
                whitePixels++;
            }
        }

        return whitePixels / width >= 0.98;
    };

    const maximumMargin = Math.floor(height * 0.3);
    let topMargin = 0;
    let bottomMargin = 0;

    while (topMargin < maximumMargin && isWhiteRow(topMargin)) {
        topMargin++;
    }

    while (bottomMargin < maximumMargin && isWhiteRow(height - bottomMargin - 1)) {
        bottomMargin++;
    }

    if (
        topMargin < 2
        || bottomMargin < 2
        || topMargin + bottomMargin > height * 0.5
        || Math.abs(topMargin - bottomMargin) > height * 0.05
        || isWhiteRow(Math.floor(height / 2))
    ) {
        return;
    }

    const croppedHeight = height - topMargin - bottomMargin;
    const squareSize = Math.min(width, croppedHeight);
    const horizontalCrop = (width - squareSize) / 2;
    const verticalCrop = (croppedHeight - squareSize) / 2;
    const croppedCanvas = document.createElement('canvas');
    croppedCanvas.width = squareSize;
    croppedCanvas.height = squareSize;

    const croppedContext = croppedCanvas.getContext('2d');

    if (!croppedContext) {
        return;
    }

    croppedContext.drawImage(
        image,
        horizontalCrop,
        topMargin + verticalCrop,
        squareSize,
        squareSize,
        0,
        0,
        squareSize,
        squareSize,
    );
    image.src = croppedCanvas.toDataURL('image/png');
}

document.querySelectorAll('.song-cover img').forEach(cropWhiteCoverMargins);

document.querySelectorAll('[data-bulk-song-files]').forEach(input => {
    const maximumFiles = Number(input.dataset.maxFiles);

    input.addEventListener('change', () => {
        const exceedsMaximum = input.files.length > maximumFiles;

        input.setCustomValidity(
            exceedsMaximum ? `Select no more than ${maximumFiles} MP3 files at once.` : '',
        );

        if (exceedsMaximum) {
            input.reportValidity();
        }
    });
});

function createAudioVolumeBoost(audio, slider, label) {
    let volumeGain;

    function setVolume() {
        label.textContent = `${slider.value}%`;
        if (volumeGain) {
            volumeGain.gain.setTargetAtTime(
                Number(slider.value) / 100,
                sharedAudioContext.currentTime,
                0.02,
            );
        }
    }

    slider.addEventListener('input', setVolume);

    return {
        enable() {
            if (!window.AudioContext) {
                return Promise.resolve();
            }

            if (!sharedAudioContext) {
                sharedAudioContext = new AudioContext();
            }

            if (!volumeGain) {
                const source = sharedAudioContext.createMediaElementSource(audio);
                volumeGain = sharedAudioContext.createGain();

                source.connect(volumeGain);
                volumeGain.connect(sharedAudioContext.destination);
            }

            setVolume();

            return sharedAudioContext.resume();
        },
    };
}

document.querySelectorAll('[data-audio-preview]').forEach(preview => {
    const audio = preview.querySelector('audio');
    const playButton = preview.querySelector('[data-audio-toggle]');
    const playIcon = playButton.querySelector('span');
    const seekSlider = preview.querySelector('[data-audio-seek]');
    const timeLabel = preview.querySelector('[data-audio-time]');
    const volumeSlider = preview.querySelector('[data-audio-volume]');
    const volumeLabel = preview.querySelector('[data-volume-label]');
    const volumeStatus = preview.querySelector('[data-volume-status]');
    const volumeBoost = createAudioVolumeBoost(audio, volumeSlider, volumeLabel);

    function formatAudioTime(seconds) {
        if (!Number.isFinite(seconds)) {
            return '0:00';
        }

        const wholeSeconds = Math.floor(seconds);
        const minutes = Math.floor(wholeSeconds / 60);
        const remainingSeconds = String(wholeSeconds % 60).padStart(2, '0');

        return `${minutes}:${remainingSeconds}`;
    }

    function updateSeekSlider() {
        const duration = audio.duration;
        const hasDuration = Number.isFinite(duration) && duration > 0;

        seekSlider.disabled = !hasDuration;

        if (audio.seeking) {
            return;
        }

        if (hasDuration) {
            seekSlider.value = String(Math.round((audio.currentTime / duration) * 1000));
        }

        timeLabel.textContent = `${formatAudioTime(audio.currentTime)} / ${formatAudioTime(duration)}`;
    }

    seekSlider.addEventListener('input', () => {
        if (Number.isFinite(audio.duration) && audio.duration > 0) {
            const seekTime = (Number(seekSlider.value) / 1000) * audio.duration;

            timeLabel.textContent = `${formatAudioTime(seekTime)} / ${formatAudioTime(audio.duration)}`;
            audio.currentTime = seekTime;
        }
    });

    audio.addEventListener('loadedmetadata', updateSeekSlider);
    audio.addEventListener('durationchange', updateSeekSlider);
    audio.addEventListener('timeupdate', updateSeekSlider);
    audio.addEventListener('seeked', updateSeekSlider);

    function updatePlayButton() {
        const isPlaying = !audio.paused && !audio.ended;
        playIcon.textContent = isPlaying ? 'Ⅱ' : '▶';
        playButton.setAttribute('aria-label', `${isPlaying ? 'Pause' : 'Play'} song`);
        playButton.title = isPlaying ? 'Pause song' : 'Play song';
    }

    playButton.addEventListener('click', async () => {
        if (!audio.paused) {
            audio.pause();
            return;
        }

        playButton.disabled = true;

        try {
            const audioContextReady = volumeBoost.enable();
            const playbackStarted = audio.play();
            await Promise.all([audioContextReady, playbackStarted]);
            volumeStatus.textContent = '';
        } catch {
            audio.pause();
            volumeStatus.textContent = 'Could not play this song. Check your browser audio settings and try again.';
        } finally {
            playButton.disabled = false;
            updatePlayButton();
        }
    });

    audio.addEventListener('play', updatePlayButton);
    audio.addEventListener('pause', updatePlayButton);
    audio.addEventListener('ended', updatePlayButton);
});

const game = document.querySelector('[data-song-game]');

if (game) {
    const audio = game.querySelector('audio');
    const durationSlider = game.querySelector('[data-clip-duration]');
    const durationLabel = game.querySelector('[data-duration-label]');
    const volumeSlider = game.querySelector('[data-game-volume]');
    const volumeLabel = game.querySelector('[data-volume-label]');
    const optionsContainer = game.querySelector('[data-game-options]');
    const message = game.querySelector('[data-game-message]');
    const startButton = game.querySelector('[data-start-round]');
    const playButton = game.querySelector('[data-play-clip]');
    const guessButton = game.querySelector('[data-submit-guess]');
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    const volumeBoost = createAudioVolumeBoost(audio, volumeSlider, volumeLabel);
    let stopTimer;
    let clipStart = 0;
    let score = 0;
    let rounds = 0;

    function waitForAudioMetadata() {
        if (audio.error) {
            return Promise.reject(new Error('Could not load this audio file. Try uploading it again.'));
        }

        if (audio.readyState >= HTMLMediaElement.HAVE_METADATA) {
            return Promise.resolve();
        }

        return new Promise((resolve, reject) => {
            const cleanup = () => {
                audio.removeEventListener('loadedmetadata', onLoaded);
                audio.removeEventListener('error', onError);
            };
            const onLoaded = () => {
                cleanup();
                resolve();
            };
            const onError = () => {
                cleanup();
                reject(new Error('Could not load this audio file. Try uploading it again.'));
            };

            audio.addEventListener('loadedmetadata', onLoaded, { once: true });
            audio.addEventListener('error', onError, { once: true });
        });
    }

    durationSlider.addEventListener('input', () => {
        durationLabel.textContent = `${Number(durationSlider.value).toFixed(1)} seconds`;
    });

    async function postJson(url, payload) {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(payload),
        });
        const data = await response.json();

        if (!response.ok) {
            throw new Error(data.message ?? 'Something went wrong. Please try again.');
        }

        return data;
    }

    startButton.addEventListener('click', async () => {
        startButton.disabled = true;
        message.textContent = 'Choosing a song...';

        try {
            const data = await postJson(game.dataset.roundUrl, {
                playlist_id: game.dataset.playlistId,
            });

            window.clearTimeout(stopTimer);
            audio.pause();
            audio.src = data.audio_url;
            clipStart = Number(data.start_seconds);
            audio.load();
            await waitForAudioMetadata();
            optionsContainer.replaceChildren();

            data.options.forEach(option => {
                const label = document.createElement('label');
                const input = document.createElement('input');
                const title = document.createElement('span');

                label.className = 'game-option';
                input.type = 'radio';
                input.name = 'song-choice';
                input.value = option.id;
                title.textContent = option.artist
                    ? `${option.title} — ${option.artist}`
                    : option.title;
                label.append(input, title);
                optionsContainer.append(label);
            });

            game.querySelector('[data-game-controls]').hidden = false;
            guessButton.disabled = false;
            playButton.disabled = false;
            message.textContent = 'Listen to the clip, then choose your answer.';
        } catch (error) {
            message.textContent = error.message;
        } finally {
            startButton.disabled = false;
        }
    });

    playButton.addEventListener('click', async () => {
        if (!audio.src) {
            return;
        }

        window.clearTimeout(stopTimer);
        audio.pause();

        try {
            const audioContextReady = volumeBoost.enable();
            audio.currentTime = clipStart;
            const playbackStarted = audio.play();

            await Promise.all([audioContextReady, playbackStarted]);
            stopTimer = window.setTimeout(() => audio.pause(), Number(durationSlider.value) * 1000);
        } catch (error) {
            audio.pause();
            message.textContent = error.message ?? 'Could not play this audio. Check your browser audio settings and try again.';
        }
    });

    guessButton.addEventListener('click', async () => {
        const selectedOption = optionsContainer.querySelector('input[name="song-choice"]:checked');

        if (!selectedOption) {
            message.textContent = 'Choose a song before submitting your guess.';
            return;
        }

        guessButton.disabled = true;

        try {
            const data = await postJson(game.dataset.guessUrl, {
                choice: selectedOption.value,
                duration: durationSlider.value,
            });
            const answer = data.artist ? `${data.title} — ${data.artist}` : data.title;

            rounds += 1;
            if (data.correct) {
                score += 1;
            }

            game.querySelector('[data-score]').textContent = `${score} / ${rounds}`;
            message.textContent = data.correct
                ? `Correct! The song was ${answer}.`
                : `Not quite — the song was ${answer}.`;
            window.clearTimeout(stopTimer);
            audio.pause();
            playButton.disabled = true;
            optionsContainer.querySelectorAll('input').forEach(input => {
                input.disabled = true;
            });
        } catch (error) {
            message.textContent = error.message;
            guessButton.disabled = false;
        }
    });
}
