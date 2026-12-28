$(function () {
    //click on a circle with a picture: shows it large with name and qualification
    var shown = null;

    function close() {
        if (shown) {
            shown.popover('destroy');
            shown = null;
            $('body').removeClass('avatar-open');
        }
    }

    $(document).on('click', function (event) {
        if ($(event.target).closest('.popover').length) return;

        var button = $(event.target).closest('button.avatar');
        var again = shown && shown.is(button);
        close();
        //the picture is removed if it cannot be loaded
        if (again || !button.find('img').length) return;

        shown = button;
        $('body').addClass('avatar-open');
        button.popover({
            container: 'body',
            trigger: 'manual',
            placement: 'auto top',
            viewport: { selector: 'body', padding: 8 },
            animation: false,
            html: true,
            content: $('<div class="avatar-large">').append(
                $('<img alt="">').attr('src', button.find('img').attr('src')),
                $('<strong>').text(button.attr('data-name')),
                $('<small>').text(button.attr('data-detail'))
            )
        }).popover('show');
    }).on('keydown', function (event) {
        if (event.key === 'Escape') close();
    });

    //photos of phones are too large to be sent: cut out the middle and reduce it. The server accepts nothing else.
    $('#picture-file').on('change', function () {
        var input = this;
        if (!input.files.length) return;

        function refuse() {
            showNotification('alert-warning', 'Das Bild kann nicht gelesen werden. Bitte wähle ein Bild im Format JPEG, PNG oder WebP.', 'top', 'center', '', '');
            input.value = '';
        }

        var image = new Image();
        image.onerror = refuse;
        image.onload = function () {
            //the browser has already turned the picture upright
            var side = Math.min(image.naturalWidth, image.naturalHeight), size = Math.min(side, $(input).attr('data-max-size'));
            var canvas = document.createElement('canvas');
            canvas.width = canvas.height = size;
            var context = canvas.getContext('2d');
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, size, size);
            context.imageSmoothingQuality = 'high';
            context.drawImage(image, (image.naturalWidth - side) / 2, (image.naturalHeight - side) / 2, side, side, 0, 0, size, size);
            canvas.toBlob(function (blob) {
                if (!blob) return refuse();
                var files = new DataTransfer();
                files.items.add(new File([blob], 'picture.jpg', { type: 'image/jpeg' }));
                input.files = files.files;
                input.form.submit();
            }, 'image/jpeg', 0.85);
        };
        image.src = URL.createObjectURL(input.files[0]);
    });
});
