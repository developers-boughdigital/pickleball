{{-- [venue-finder level="new"]: suburb or postcode search that opens the directory. --}}
<form method="GET" action="{{ route('play.find') }}" class="not-prose my-8 rounded-[20px] bg-court p-6 text-white" x-data="nearMe">
    <input type="hidden" name="lat" x-ref="lat" disabled>
    <input type="hidden" name="lng" x-ref="lng" disabled>
    <p class="site-h3 text-white">{{ $level ? 'Find a '.strtolower($level).' session near you' : 'Find a court near you' }}</p>
    <div class="mt-3 flex flex-wrap gap-3">
        <label class="sr-only" for="venue-finder-q">Suburb or postcode</label>
        <input id="venue-finder-q" name="q" type="search" placeholder="Suburb or postcode" class="site-field min-w-0 flex-[1_1_220px]">
        <button class="site-btn-ball min-h-14 px-6 text-base sm:text-lg">Search</button>
    </div>
    <button type="button" class="mt-3 font-bold text-white underline" @click="locate()" x-text="locating ? 'Finding you…' : 'Use my location'">Use my location</button>
    <p x-show="problem" x-text="problem" x-cloak class="mt-2 text-white"></p>
</form>
