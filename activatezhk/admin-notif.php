<?php
defined('ABSPATH') || exit ("no access");
if( empty($this->ca2d86655889231699b681bfd3cd130d) ): ?>
    <div class="notice notice-error">
        <?php if (version_compare(PHP_VERSION, '7.0.0') >= 0):?>
        <p>
            <?php printf(esc_html__( 'To activating %s, please insert your license key', 'guard-gn-e15d84c5f6f9d65d010548a10545c' ), esc_html__($this->f64179cf5b27c55e0ece28572dd31d, 'guard-gn-e15d84c5f6f9d65d010548a10545c')); ?>
            <a href="<?php echo admin_url( 'admin.php?page='.$this->dbcea58278fcacdde9116c79069ac ); ?>" class="button button-primary"><?php _e('Active License', 'guard-gn-e15d84c5f6f9d65d010548a10545c'); ?></a>
        </p>
        <?php else:?>
            <p>
                <?php printf(esc_html__( 'The PHP version of the website is lower than 7.0. Ask your host administrator to upgrade PHP version to activate %s. ', 'guard-gn-e15d84c5f6f9d65d010548a10545c' ), esc_html__($this->f64179cf5b27c55e0ece28572dd31d, 'guard-gn-e15d84c5f6f9d65d010548a10545c')); ?>
            </p>
    <?php endif; ?>
    </div>
<?php elseif( $this->f953c039185c2a7560852d238c===true ): ?>
    <div class="notice notice-error">
        <p>
            <?php printf(esc_html__( 'Something is wrong with your %s license. Please check it.', 'guard-gn-e15d84c5f6f9d65d010548a10545c' ), esc_html__($this->f64179cf5b27c55e0ece28572dd31d, 'guard-gn-e15d84c5f6f9d65d010548a10545c')); ?>
            <a href="<?php echo admin_url( 'admin.php?page='.$this->dbcea58278fcacdde9116c79069ac ); ?>" class="button button-primary"><?php _e('Check Now', 'guard-gn-e15d84c5f6f9d65d010548a10545c'); ?></a>
        </p>
    </div>
<?php endif; ?>