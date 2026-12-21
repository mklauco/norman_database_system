@verbatim
<script>
  window.dctVersions = function (cfg) {
    const empty = {
      id: null,
      label: '',
      file_name: '',
      is_processed: false,
      urls: {},
      req: { name: false, delivery: false, processed_by: false, processed_at: false },
      defaults: {},
      view: [],
    };

    return {
      versions: cfg.versions,
      datasetFileName: cfg.datasetFileName,
      current: cfg.openId,
      errorsActive: cfg.openKey !== null,
      form: Object.assign({}, cfg.blank),
      touched: {},
      returnTo: cfg.returnTo || 'show',
      snapshot: null,
      datasetState() {
        const form = cfg.guardForm ? document.getElementById(cfg.guardForm) : null;
        if (!form) {
          return null;
        }
        const pairs = [];
        new FormData(form).forEach((value, key) => {
          if (key !== '_token' && key !== '_method' && typeof value === 'string') {
            pairs.push(key + '=' + value);
          }
        });
        return pairs.join('\u0001');
      },
      init() {
        if (cfg.guardForm) {
          this.$nextTick(() => { this.snapshot = this.datasetState(); });
        }
        if (cfg.openKey) {
          const base = cfg.openKey === 'add' ? {} : this.defaultsFor(cfg.openKey, cfg.openId);
          this.form = Object.assign({}, cfg.blank, base, cfg.old);
          this.touched = { received_at: true, received_by: true };
        }
      },
      get v() {
        return this.versions[this.current] || empty;
      },
      defaultsFor(win, id) {
        if (win === 'add') {
          return cfg.addDefaults;
        }
        const version = this.versions[id];
        return version && version.defaults[win] ? version.defaults[win] : {};
      },
      openWin(win, id = null) {
        if (cfg.guardForm && win !== 'view' && win !== 'history' && this.snapshot !== null && this.datasetState() !== this.snapshot) {
          if (!window.confirm('You have changed the dataset and not saved it. Saving a version will discard these changes. Continue?')) {
            return;
          }
        }
        this.current = id;
        this.errorsActive = false;
        this.touched = {};
        this.form = Object.assign({}, cfg.blank, this.defaultsFor(win, id));
        this.$nextTick(() => this.$dispatch('open-modal', 'version-' + win));
      },
      onOlderToggle() {
        const older = this.form.is_older_version;
        ['received_at', 'received_by'].forEach((key) => {
          if (!this.touched[key]) {
            this.form[key] = older ? '' : cfg.addDefaults[key];
          }
        });
      },
    };
  };
</script>
@endverbatim
