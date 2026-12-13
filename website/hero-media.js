function createHeroCarousel(frame, video, toggle, soundToggle, audio, reducedMotion = false) {
  let mode = 'photo';
  let paused = reducedMotion;
  let active = true;
  let wantedVideo = false;
  let revision = 0;
  let timer;
  let soundOn = false;
  const music = createPondAmbience(audio, () => {
    soundOn = false;
    updateSoundControl();
  }, 1.5);

  function updateSoundControl() {
    soundToggle.hidden = mode !== 'video' || !active || paused;
    soundToggle.setAttribute('aria-pressed', String(soundOn));
    soundToggle.setAttribute('title', soundOn ? 'Ton ausschalten' : 'Ton einschalten');
  }

  function updateControl() {
    toggle.hidden = false;
    toggle.dataset.paused = String(paused);
    const label = paused ? 'Bildwechsel fortsetzen' : 'Bildwechsel pausieren';
    toggle.setAttribute('aria-label', label);
    toggle.setAttribute('title', label);
  }

  function hold(immediate = true) {
    clearTimeout(timer);
    wantedVideo = false;
    revision++;
    soundOn = false;
    music.stop(immediate);
    video.pause();
    updateSoundControl();
  }

  function showPhoto(immediate = true) {
    hold(immediate);
    mode = 'photo';
    updateSoundControl();
    frame.classList.remove('is-video');
    if (active && !paused) timer = setTimeout(() => void playVideo(true), 7000);
  }

  async function playVideo(restart) {
    clearTimeout(timer);
    wantedVideo = true;
    const attempt = ++revision;
    try {
      video.muted = true;
      if (!video.getAttribute('src')) video.setAttribute('src', video.dataset.src);
      if (restart) video.currentTime = 0;
      await video.play();
      if (attempt !== revision) {
        if (!wantedVideo) video.pause();
        return;
      }
      mode = 'video';
      frame.classList.add('is-video');
      updateSoundControl();
    } catch {
      if (attempt !== revision) return;
      paused = true;
      showPhoto();
      updateControl();
    }
  }

  toggle.addEventListener('click', () => {
    paused = !paused;
    updateControl();
    if (paused) hold();
    else if (active) void playVideo(mode === 'photo');
  });
  soundToggle.addEventListener('click', () => {
    if (soundToggle.hidden || video.paused) return;
    soundOn = !soundOn;
    updateSoundControl();
    if (soundOn) void music.start(1, video.currentTime);
    else music.stop();
  });
  video.addEventListener('ended', () => showPhoto(false));
  video.addEventListener('error', () => {
    paused = true;
    showPhoto();
    updateControl();
  });
  updateControl();
  showPhoto();

  return {
    setActive(value) {
      if (active === value) return;
      active = value;
      if (!active) hold();
      else if (!paused) {
        if (mode === 'video') void playVideo(false);
        else showPhoto();
      }
    }
  };
}
