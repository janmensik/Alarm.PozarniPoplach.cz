const AUTH_POLL_INTERVAL_MS = 5 * 1000;
const DISPATCH_POLL_INTERVAL_MS = 30 * 1000;

function alarmSystem(apiUrl, authBaseUrl, calendarUrl) {
  return {
    data: null,
    calendarEvents: null,
    loading: false,
    currentTime: "00:00:00",
    timerSeconds: 0,
    timerDisplay: "00:00",
    lastEventId: null,
    audioEnabled: true,
    isOnline: true,
    connectionError: null,
    isSyncing: false,
    appVersion: null,
    dispatchedAtMs: null,

    // Auth State
    isAuthorized: false,
    lastCalendarFetchTime: 0,
    deviceUuid: null,
    refreshToken: null,
    qrCodeData: null,
    deviceCode: null,
    verificationUrl: null,
    authStatus: 'initializing', // initializing, pending, authorized, error
    pollInterval: null,

    async init() {
      this.updateClock();
      this.checkAudioAutoplay();

      // Load or generate device UUID
      this.deviceUuid = localStorage.getItem("alarm_device_uuid");
      if (!this.deviceUuid) {
        if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
          this.deviceUuid = crypto.randomUUID();
        } else {
          // Fallback for older browsers and Android TVs
          this.deviceUuid = 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
            const r = Math.random() * 16 | 0;
            const v = c === 'x' ? r : (r & 0x3 | 0x8);
            return v.toString(16);
          });
        }
        localStorage.setItem("alarm_device_uuid", this.deviceUuid);
      }

      this.refreshToken = localStorage.getItem("alarm_refresh_token");

      if (this.refreshToken) {
        await this.validateAndStart();
      } else {
        await this.startAuthFlow();
      }

      // Single ticker for clock and timer updates to conserve CPU resources
      setInterval(() => {
        this.updateClock();
        this.updateTimer();
      }, 1000);

      // Check for updates every 10 minutes (600,000 ms)
      this.checkUpdate();
      setInterval(() => this.checkUpdate(), 600000);
    },

    async checkUpdate() {
      try {
        const response = await fetch(`${window.location.origin}/api/version?t=${Date.now()}`);
        const result = await response.json();

        if (result.success) {
          if (!this.appVersion) {
            this.appVersion = result.version;
          } else if (this.appVersion !== result.version) {
            console.log("New version detected, reloading...");
            window.location.reload(true);
          }
        }
      } catch (e) {
        // Ignore network errors
      }
    },

    async validateAndStart() {
      this.loading = true;
      try {
        const response = await fetch(`${authBaseUrl}/validate`, {
          headers: {
            'X-Device-Uuid': this.deviceUuid,
            'X-Device-Token': this.refreshToken
          }
        });
        const result = await response.json();

        if (result.success) {
          this.isAuthorized = true;
          this.authStatus = 'authorized';
          this.preloadSounds();
          this.fetchData();
          if (this.dataInterval) clearInterval(this.dataInterval);
          this.dataInterval = setInterval(() => this.fetchData(), DISPATCH_POLL_INTERVAL_MS);
        } else {
          // Token invalid or expired
          this.refreshToken = null;
          localStorage.removeItem("alarm_refresh_token");
          await this.startAuthFlow();
        }
      } catch (e) {
        console.error("Validation failed", e);
        this.authStatus = 'error';
        this.isOnline = false;
        // Retry validation later if it was a network error
        setTimeout(() => this.validateAndStart(), 10000);
      } finally {
        this.loading = false;
      }
    },

    async startAuthFlow() {
      this.authStatus = 'pending';
      try {
        const response = await fetch(`${authBaseUrl}/init?uuid=${this.deviceUuid}`);
        const result = await response.json();

        if (result.success) {
          this.qrCodeData = result.qr_code_data;
          this.deviceCode = result.device_code;
          this.verificationUrl = result.verification_url;
          this.startPolling(result.device_code);
        } else {
          this.authStatus = 'error';
        }
      } catch (e) {
        console.error("Auth init failed", e);
        this.authStatus = 'error';
        setTimeout(() => this.startAuthFlow(), 10000);
      }
    },

    startPolling(deviceCode) {
      if (this.pollInterval) clearInterval(this.pollInterval);

      this.pollInterval = setInterval(async () => {
        try {
          const response = await fetch(`${authBaseUrl}/poll?code=${deviceCode}`);
          const result = await response.json();

          if (result.success && result.status === 'linked') {
            clearInterval(this.pollInterval);
            await this.finalizeAuthorization(deviceCode);
          } else if (result.status === 'expired') {
            clearInterval(this.pollInterval);
            this.startAuthFlow();
          }
        } catch (e) {
          console.error("Polling error", e);
        }
      }, AUTH_POLL_INTERVAL_MS);
    },

    async finalizeAuthorization(deviceCode) {
      try {
        const response = await fetch(`${authBaseUrl}/authorize?code=${deviceCode}`);
        const result = await response.json();

        if (result.success) {
          this.refreshToken = result.refresh_token;
          localStorage.setItem("alarm_refresh_token", this.refreshToken);
          this.isAuthorized = true;
          this.authStatus = 'authorized';
          this.preloadSounds();

          // Cleanup URL if we are on /login or other non-root path
          if (window.location.pathname !== '/' && window.location.pathname !== '') {
            window.location.href = '/';
          } else {
            this.fetchData();
            if (this.dataInterval) clearInterval(this.dataInterval);
            this.dataInterval = setInterval(() => this.fetchData(), DISPATCH_POLL_INTERVAL_MS);
          }
        }
      } catch (e) {
        console.error("Finalization failed", e);
      }
    },

    checkAudioAutoplay() {
      try {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        const ctx = new AudioContext();
        this.audioEnabled = ctx.state === "running";
        if (ctx.state !== "closed") ctx.close().catch(() => {});
      } catch (e) {
        this.audioEnabled = false;
      }
    },

    toggleAudio() {
      this.audioEnabled = !this.audioEnabled;
    },

    preloadSounds() {
      const soundStart = document.getElementById('alarm-sound-start');
      if (soundStart) soundStart.load();
      const soundLimit = document.getElementById('alarm-sound-limit');
      if (soundLimit) soundLimit.load();
    },

    updateClock() {
      const now = new Date();
      this.currentTime = now.getHours().toString().padStart(2, "0") + ":" + now.getMinutes().toString().padStart(2, "0") + ":" + now.getSeconds().toString().padStart(2, "0");
    },

    async fetchData() {
      if (!this.isAuthorized) return;

      this.loading = true;
      this.isSyncing = true;
      try {
        // We pass the auth credentials in headers
        const response = await fetch(apiUrl, {
          headers: {
            'X-Device-Uuid': this.deviceUuid,
            'X-Device-Token': this.refreshToken
          }
        });

        if (response.status === 401) {
          // Device was likely deleted or token invalidated
          console.warn("Authorization revoked by server. Restarting auth flow.");
          this.refreshToken = null;
          localStorage.removeItem("alarm_refresh_token");
          this.isAuthorized = false;
          await this.startAuthFlow();
          return;
        }

        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }
        const newData = await response.json();

        const eventId = newData.dispatch_identification || newData.dispatched_at_ts;
        if (eventId !== this.lastEventId) {
          if (this.lastEventId !== null) {
            this.playAlert("start");
          }
          this.lastEventId = eventId;
        }

        this.data = newData;
        this.dispatchedAtMs = newData.dispatched_at_ts ? newData.dispatched_at_ts * 1000 : null;

        // If peacetime, no ad, and calendar is enabled for this device, fetch calendar
        if (this.data.dispatch_status === 'peacetime' && !this.data.ad && this.data.calendar_show) {
          // Cache calendar events for 1 hour to reduce API calls
          const now = Date.now();
          if (!this.calendarEvents || (now - this.lastCalendarFetchTime) > 3600000) {
            this.fetchCalendar();
          }
        } else {
          this.calendarEvents = null;
        }

        this.isOnline = true;
        this.connectionError = null;
      } catch (error) {
        console.error("API Error:", error);
        this.isOnline = false;

        // Check if it is a general internet issue or specifically our API
        if (!navigator.onLine) {
          this.connectionError = 'no_internet';
        } else {
          this.connectionError = 'api_unreachable';
        }
      } finally {
        this.loading = false;
        setTimeout(() => {
          this.isSyncing = false;
        }, 1000);
      }
    },

    async fetchCalendar() {
      try {
        const response = await fetch(calendarUrl, {
          headers: {
            'X-Device-Uuid': this.deviceUuid,
            'X-Device-Token': this.refreshToken
          }
        });

        if (response.ok) {
          this.calendarEvents = await response.json();
          this.lastCalendarFetchTime = Date.now();
        } else if (response.status === 403 || response.status === 404) {
          this.calendarEvents = [];
          this.lastCalendarFetchTime = Date.now();
        }
      } catch (error) {
        console.error("Calendar API Error:", error);
      }
    },

    updateTimer() {
      if (!this.dispatchedAtMs) return;

      const diff = Math.floor((Date.now() - this.dispatchedAtMs) / 1000);

      if (diff >= 0) {
        this.timerSeconds = diff;
        const mins = Math.floor(diff / 60).toString().padStart(2, "0");
        const secs = (diff % 60).toString().padStart(2, "0");
        this.timerDisplay = `${mins}:${secs}`;

        if (diff === 600) {
          this.playAlert("limit");
        }
      }
    },

    playAlert(type) {
      if (!this.audioEnabled) return;
      const el = document.getElementById(`alarm-sound-${type}`);
      if (el) {
        el.play().catch((e) => {
          console.log("Audio blocked:", e);
          this.audioEnabled = false;
        });
      }
    },

    formatDate(ts) {
      if (!ts) return "";
      const d = new Date(ts * 1000);
      return d.toLocaleString("cs-CZ");
    },

    isFullDay(event) {
      const start = new Date(event.start);
      const end = new Date(event.end);
      
      // Check if both times are 00:00:00
      const hasNoTime = start.getHours() === 0 && start.getMinutes() === 0 && 
                        end.getHours() === 0 && end.getMinutes() === 0;
      
      // If it's exactly 24 hours apart and starts at midnight, it's a full day
      return hasNoTime && (end - start) === 86400000;
    },

    isMultiDay(event) {
      const start = new Date(event.start);
      const end = new Date(event.end);
      
      // Compare dates only
      return start.toLocaleDateString() !== end.toLocaleDateString();
    },
  };
}
