@props([
    'label' => 'More actions',
])

<div
  class="relative inline-block"
  x-data="{
    menuOpen: false,
    top: 0,
    left: 0,
    toggle() {
      if (this.menuOpen) {
        this.menuOpen = false;
        return;
      }
      const rect = this.$refs.trigger.getBoundingClientRect();
      this.top = rect.bottom + 4;
      this.left = Math.max(8, rect.right - 208);
      this.menuOpen = true;
      this.$nextTick(() => {
        const height = this.$refs.panel.offsetHeight;
        if (this.top + height > window.innerHeight - 8) {
          this.top = Math.max(8, rect.top - height - 4);
        }
      });
    },
  }"
  x-on:click.outside="menuOpen = false"
  x-on:keydown.escape.window="menuOpen = false"
  x-on:scroll.window.capture="menuOpen = false"
  x-on:resize.window="menuOpen = false"
>
  <button
    type="button"
    x-ref="trigger"
    x-on:click="toggle()"
    title="{{ $label }}"
    aria-label="{{ $label }}"
    aria-haspopup="menu"
    x-bind:aria-expanded="menuOpen"
    class="inline-flex h-8 w-8 items-center justify-center rounded-md text-gray-600 hover:bg-gray-100 hover:text-gray-900 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-lime-500 transition"
  >
    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
      <circle cx="5" cy="12" r="1.75" />
      <circle cx="12" cy="12" r="1.75" />
      <circle cx="19" cy="12" r="1.75" />
    </svg>
  </button>

  <div
    x-ref="panel"
    x-show="menuOpen"
    x-cloak
    role="menu"
    style="display: none;"
    x-bind:style="{ position: 'fixed', top: top + 'px', left: left + 'px' }"
    x-on:click="menuOpen = false"
    class="z-40 w-52 rounded-md bg-white py-1 shadow-lg ring-1 ring-black/5"
  >
    {{ $slot }}
  </div>
</div>
