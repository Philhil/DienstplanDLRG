{{-- Turns <textarea id="editor"> into an editor. The id must not be "tinymce": it would hide the variable of the plugin. --}}
<script src="/plugins/tinymce/tinymce.min.js"></script>
<script>
    tinymce.init({
        selector: 'textarea#editor',
        license_key: 'gpl',
        height: 400,
        plugins: 'advlist autolink lists link image charmap preview anchor pagebreak searchreplace wordcount visualblocks visualchars code fullscreen insertdatetime media nonbreaking save table directionality emoticons',
        toolbar1: 'undo redo | styles | bold italic | alignleft aligncenter alignright alignjustify | bullist numlist outdent indent | link image',
        toolbar2: 'print preview media | forecolor backcolor emoticons',
        image_advtab: true,
        promotion: false
    });
</script>
