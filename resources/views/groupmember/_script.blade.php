<script>
    $('.select-all').on('change', function () {
        $(this).closest('table').find('tbody input[type=checkbox]').prop('checked', this.checked);
    });
</script>
