<script>
    document.addEventListener('livewire:init', () => {
        Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                if (status === 419) {
                    preventDefault();
                    window.location.assign(@js(route('errors.expired', ['panel' => $panel])));
                }
            });
        });
    });
</script>
