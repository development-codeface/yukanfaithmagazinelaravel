<script src="{{ \App\Support\VersionedAsset::url('ckeditor/ckeditor.js') }}"></script>
<script>
    document.querySelectorAll('.plan-description-editor').forEach(function (field) {
        CKEDITOR.replace(field.id, { height: 180, removePlugins: 'exportpdf', toolbar: [
            ['Bold', 'Italic', 'Underline', 'RemoveFormat'], ['BulletedList', 'NumberedList', 'Undo', 'Redo']
        ] });
    });
    document.querySelector('form').addEventListener('submit', function () {
        Object.values(CKEDITOR.instances).forEach(function (editor) { editor.updateElement(); });
    });
</script>
