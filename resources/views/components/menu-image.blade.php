@props(['menu'])
<img {{ $attributes }} src="{{ $menu->image_url }}" alt="{{ $menu->name }}"
     data-fallback="{{ $menu->fallback_url }}"
     onerror="if (this.src === this.dataset.fallback) { this.hidden = true } else { this.src = this.dataset.fallback }">
