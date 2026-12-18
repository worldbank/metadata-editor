<div class="container">
    <div class="row">
        <div class="col-sm-12">
            <h1><?php echo t('profile'); ?></h1>
        </div>
    </div>


    <div class="row mt-lg-3 mb-5">
        <!-- tab-heading -->
        <div class="col-12 col-sm-12">
            <div class="wb-tab-heading px-3">
                <table class="table">
                    <tbody>
                        <tr>
                            <td><?php echo $user->first_name . ' ' . $user->last_name; ?></td>
                            <td align="right"><?php echo anchor('auth/edit_profile', t('edit')); ?></td>
                        </tr>
                        <tr>
                            <td><?php echo t('name'); ?></td>
                            <td><?php echo $user->first_name . ' ' . $user->last_name; ?></td>
                        </tr>

                        <tr>
                            <td><?php echo t('email'); ?></td>
                            <td><?php echo $user->email; ?></td>
                        </tr>

                        <tr>
                            <td><?php echo t('company'); ?></td>
                            <td><?php echo $user->company; ?></td>
                        </tr>

                        <tr>
                            <td><?php echo t('phone'); ?></td>
                            <td><?php echo $user->phone; ?></td>
                        </tr>

                        <tr>
                            <td><?php echo t('country'); ?></td>
                            <td><?php echo $user->country; ?></td>
                        </tr>

                    </tbody>
                </table>

            </div>
        </div>
    </div>


    <?php $csrf_fields = '<input type="hidden" name="' . html_escape($api_key_csrf['keys']['name']) . '" value="' . html_escape($api_key_csrf['name']) . '" />'
        . '<input type="hidden" name="' . html_escape($api_key_csrf['keys']['value']) . '" value="' . html_escape($api_key_csrf['value']) . '" />'; ?>

    <div class="row">
        <div class="col-md-12">
            <h3><?php echo t('api_keys'); ?></h3>
        </div>
    </div>

    <?php if (!empty($api_key_error)) : ?>
        <div class="alert alert-warning"><?php echo html_escape($api_key_error); ?></div>
    <?php endif; ?>

    <?php if (!empty($new_api_key)) : ?>
        <div class="alert alert-primary" role="alert">
            <h5><?php echo t('new_api_key_generated'); ?></h5>
            <p class="mb-2"><strong><?php echo t('api_key_save_now'); ?></strong></p>
            <div class="input-group">
                <input type="text" class="form-control text-monospace bg-light" id="new_api_key" value="<?php echo html_escape($new_api_key); ?>" readonly>
                <div class="input-group-append">
                    <button class="btn btn-outline-secondary" type="button" id="copy_new_api_key"><?php echo t('copy'); ?></button>
                </div>
            </div>
        </div>
        <script>
            document.getElementById('copy_new_api_key').addEventListener('click', function () {
                var input = document.getElementById('new_api_key');
                var button = this;
                input.select();
                var done = function () { button.textContent = <?php echo json_encode(t('api_key_copied')); ?>; };
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(input.value).then(done);
                } else {
                    document.execCommand('copy');
                    done();
                }
            });
        </script>
    <?php endif; ?>

    <?php if (!empty($api_key_can_generate)) : ?>
        <form method="post" action="<?php echo site_url('auth/generate_api_key'); ?>" class="form-inline mb-3">
            <?php echo $csrf_fields; ?>
            <label class="sr-only" for="api_key_name"><?php echo t('api_key_name'); ?></label>
            <input type="text" class="form-control form-control-sm mr-2" id="api_key_name" name="name" maxlength="100" placeholder="<?php echo html_escape(t('api_key_name_placeholder')); ?>">
            <button type="submit" class="btn btn-primary btn-sm"><?php echo t('generate_api_key'); ?></button>
        </form>
    <?php endif; ?>

    <div class="row mt-lg-3 mb-5">
        <div class="col-md-12">
            <div class="wb-tab-heading px-3">
                <?php if (is_array($api_keys) && count($api_keys) > 0) : ?>

                    <table class="table">
                        <thead>
                            <tr>
                                <th><?php echo t('api_key'); ?></th>
                                <th><?php echo t('name'); ?></th>
                                <th><?php echo t('created'); ?></th>
                                <th><?php echo t('last_used'); ?></th>
                                <th><?php echo t('status'); ?></th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($api_keys as $key_data) : ?>
                                <tr>
                                    <td><code><?php echo html_escape($key_data['prefix']); ?></code></td>
                                    <td><?php echo $key_data['name'] ? html_escape($key_data['name']) : '-'; ?></td>
                                    <td><?php echo $key_data['date_created'] ? date('Y-m-d H:i', (int) $key_data['date_created']) : '-'; ?></td>
                                    <td><?php echo $key_data['last_used_at'] ? date('Y-m-d H:i', (int) $key_data['last_used_at']) : t('never'); ?></td>
                                    <td>
                                        <?php if ($key_data['is_expired']) : ?>
                                            <span class="badge badge-warning"><?php echo t('expired'); ?></span>
                                        <?php else : ?>
                                            <span class="badge badge-success"><?php echo t('active'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-right">
                                        <form method="post" action="<?php echo site_url('auth/delete_api_key'); ?>" class="d-inline mb-0" onsubmit="return confirm(<?php echo html_escape(json_encode(t('confirm_delete_api_key'))); ?>);">
                                            <?php echo $csrf_fields; ?>
                                            <input type="hidden" name="key_id" value="<?php echo (int) $key_data['id']; ?>">
                                            <button type="submit" class="btn btn-link text-danger p-0 align-baseline"><?php echo t('delete'); ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <div class="py-3"><?php echo t('no_api_keys_found'); ?></div>
                <?php endif; ?>

            </div>
        </div>
    </div>


</div> <!-- /.container -->