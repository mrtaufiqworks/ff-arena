<dialog id="crop-dialog" class="card w-[min(92vw,640px)] p-0 backdrop:bg-black/60" aria-labelledby="crop-title">
    <div class="card-pad space-y-4">
        <h2 id="crop-title" class="text-2xl font-bold">{{ __('app.crop_image') }}</h2>
        <div class="max-h-[60vh] overflow-hidden bg-[var(--surface-2)]"><img id="crop-image" alt="" class="block max-w-full"></div>
        <div class="flex justify-end gap-2">
            <button type="button" id="crop-cancel" class="btn btn-ghost">{{ __('app.cancel') }}</button>
            <button type="button" id="crop-confirm" class="btn btn-primary">{{ __('app.use_image') }}</button>
        </div>
    </div>
</dialog>
