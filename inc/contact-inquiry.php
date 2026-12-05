<?php
/**
 * お問い合わせフォームの送信内容を WordPress に保存する
 *
 * - 投稿タイプ contact_inquiry（非公開。サイト表側には出ない）
 * - 管理画面（メインサイト）の「お問い合わせ」で一覧・内容を確認
 * - メール送信（page-contact.php）とは別に、送信のたびに1件保存する
 */

/**
 * 投稿タイプ登録
 */
function akishima_register_contact_inquiry_post_type() {
    $show_ui = ! is_multisite() || is_main_site();

    register_post_type(
        'contact_inquiry',
        array(
            'labels'              => array(
                'name'               => 'お問い合わせ',
                'singular_name'      => 'お問い合わせ',
                'menu_name'          => 'お問い合わせ',
                'all_items'          => 'お問い合わせ一覧',
                'edit_item'          => 'お問い合わせ内容',
                'view_item'          => 'お問い合わせ内容',
                'search_items'       => 'お問い合わせを検索',
                'not_found'          => 'お問い合わせはまだありません',
                'not_found_in_trash' => 'ゴミ箱にお問い合わせはありません',
            ),
            'public'              => false,
            'publicly_queryable'  => false,
            'exclude_from_search' => true,
            'show_ui'             => $show_ui,
            'show_in_menu'        => $show_ui,
            'show_in_nav_menus'   => false,
            'show_in_admin_bar'   => false,
            'show_in_rest'        => false,
            'has_archive'         => false,
            'rewrite'             => false,
            'query_var'           => false,
            'can_export'          => true,
            'supports'            => array( 'title' ),
            'menu_icon'           => 'dashicons-email-alt',
            'menu_position'       => 26,
            'map_meta_cap'        => true,
            // 閲覧・削除は akishima_contact_inquiry_grant_cap() で許可したユーザーのみ。新規追加は不可。
            // edit_post / read_post / delete_post（メタ権限）は既定のままにすること。
            // ここに単一の権限名を入れると、その権限が投稿IDなしでは常に拒否される。
            'capabilities'        => array(
                'edit_posts'             => 'akishima_manage_inquiries',
                'edit_others_posts'      => 'akishima_manage_inquiries',
                'delete_posts'           => 'akishima_manage_inquiries',
                'delete_others_posts'    => 'akishima_manage_inquiries',
                'publish_posts'          => 'akishima_manage_inquiries',
                'read_private_posts'     => 'akishima_manage_inquiries',
                'edit_private_posts'     => 'akishima_manage_inquiries',
                'delete_private_posts'   => 'akishima_manage_inquiries',
                'edit_published_posts'   => 'akishima_manage_inquiries',
                'delete_published_posts' => 'akishima_manage_inquiries',
                'create_posts'           => 'do_not_allow',
            ),
        )
    );
}
add_action( 'init', 'akishima_register_contact_inquiry_post_type' );

/**
 * お問い合わせの閲覧権限。
 * このサイトの管理者アカウントは manage_options を持たない場合があるため、
 * ユーザー一覧を見られる権限（list_users）でも許可する。
 */
function akishima_contact_inquiry_grant_cap( $allcaps ) {
    if ( ! empty( $allcaps['manage_options'] ) || ! empty( $allcaps['list_users'] ) ) {
        $allcaps['akishima_manage_inquiries'] = true;
    }

    return $allcaps;
}
add_filter( 'user_has_cap', 'akishima_contact_inquiry_grant_cap' );

/**
 * 送信内容を1件保存する。失敗しても 0 を返すだけで、呼び出し側（メール送信）は止めない。
 *
 * @param string $name    お名前
 * @param string $email   メールアドレス
 * @param string $message お問い合わせ内容
 * @return int 保存した投稿ID（失敗時 0）
 */
function akishima_save_contact_inquiry( $name, $email, $message ) {
    if ( ! post_type_exists( 'contact_inquiry' ) ) {
        return 0;
    }

    $post_id = wp_insert_post(
        wp_slash(
            array(
                'post_type'    => 'contact_inquiry',
                'post_status'  => 'publish',
                'post_title'   => '【お問い合わせ】' . $name . ' 様より',
                'post_content' => $message,
            )
        ),
        true
    );

    if ( is_wp_error( $post_id ) || ! $post_id ) {
        return 0;
    }

    update_post_meta( $post_id, '_contact_name', wp_slash( $name ) );
    update_post_meta( $post_id, '_contact_email', wp_slash( $email ) );
    update_post_meta( $post_id, '_contact_mail_status', 'pending' );

    return (int) $post_id;
}

/**
 * 通知メールの送信元。
 * 独自ドメインの SPF は www228.sakura.ne.jp（このサーバー）だけを許可している。
 * さくらの初期ドメインから送ると、Gmail は迷惑メールにも入れず破棄する。
 */
function akishima_contact_from_email() {
    return 'info@akishima-jichiren.jp';
}

/**
 * 通知先。管理者メールと、追加の担当者。
 */
function akishima_contact_notification_recipients() {
    $recipients = array(
        get_option( 'admin_email' ),
        'no.1takahashi0421@gmail.com',
        'wakako0811design@gmail.com',
    );

    $clean = array();
    foreach ( $recipients as $address ) {
        $address = sanitize_email( $address );
        if ( $address && ! in_array( $address, $clean, true ) ) {
            $clean[] = $address;
        }
    }

    return $clean;
}

/**
 * この送信のあいだだけ、From を独自ドメインに固定する。
 */
function akishima_contact_mail_sending( $set = null ) {
    static $sending = false;
    if ( null !== $set ) {
        $sending = (bool) $set;
    }
    return $sending;
}

function akishima_contact_wp_mail_from( $email ) {
    if ( akishima_contact_mail_sending() ) {
        return akishima_contact_from_email();
    }
    return $email;
}
add_filter( 'wp_mail_from', 'akishima_contact_wp_mail_from' );

function akishima_contact_wp_mail_from_name( $name ) {
    if ( akishima_contact_mail_sending() ) {
        return '昭島市自治会連合会';
    }
    return $name;
}
add_filter( 'wp_mail_from_name', 'akishima_contact_wp_mail_from_name' );

function akishima_contact_phpmailer_init( $phpmailer ) {
    if ( ! akishima_contact_mail_sending() ) {
        return;
    }

    $from = akishima_contact_from_email();
    $phpmailer->setFrom( $from, '昭島市自治会連合会', false );
    // 封筒の送信元（Return-Path）も同じアドレスにする。ここがずれると SPF が失敗する。
    $phpmailer->Sender = $from;
}
add_action( 'phpmailer_init', 'akishima_contact_phpmailer_init' );

/**
 * 担当者へ通知する。1通ずつ送り、全部成功したときだけ true。
 *
 * @param string $name    お名前
 * @param string $email   送信者のメールアドレス
 * @param string $message 本文
 */
function akishima_send_contact_notification( $name, $email, $message ) {
    $recipients = akishima_contact_notification_recipients();
    if ( ! $recipients ) {
        return false;
    }

    $subject = '【お問い合わせ】' . $name . ' 様より';
    $body    = "お名前: {$name}\nメールアドレス: {$email}\n\nお問い合わせ内容:\n{$message}";
    $headers = array(
        'Content-Type: text/plain; charset=UTF-8',
        'Reply-To: ' . $email,
    );

    akishima_contact_mail_sending( true );
    $sent = true;
    foreach ( $recipients as $to ) {
        if ( ! wp_mail( $to, $subject, $body, $headers ) ) {
            $sent = false;
        }
    }
    akishima_contact_mail_sending( false );

    return $sent;
}

/**
 * 通知メールの送信結果を記録（sent / failed）
 *
 * @param int  $post_id 保存した投稿ID
 * @param bool $sent    wp_mail の結果
 */
function akishima_contact_inquiry_set_mail_status( $post_id, $sent ) {
    $post_id = (int) $post_id;
    if ( $post_id <= 0 ) {
        return;
    }

    update_post_meta( $post_id, '_contact_mail_status', $sent ? 'sent' : 'failed' );
}

/**
 * メール通知結果の表示ラベル
 */
function akishima_contact_inquiry_mail_status_label( $post_id ) {
    $status = get_post_meta( $post_id, '_contact_mail_status', true );

    if ( 'sent' === $status ) {
        return '送信済み';
    }

    if ( 'failed' === $status ) {
        return '送信失敗';
    }

    return '未確認';
}

/**
 * 一覧の列
 */
function akishima_contact_inquiry_admin_columns( $columns ) {
    return array(
        'cb'                  => isset( $columns['cb'] ) ? $columns['cb'] : '<input type="checkbox" />',
        'title'               => '件名',
        'akishima_email'      => 'メールアドレス',
        'akishima_mail_state' => 'メール通知',
        'date'                => '受信日時',
    );
}
add_filter( 'manage_contact_inquiry_posts_columns', 'akishima_contact_inquiry_admin_columns' );

function akishima_contact_inquiry_admin_column_content( $column, $post_id ) {
    if ( 'akishima_email' === $column ) {
        $email = get_post_meta( $post_id, '_contact_email', true );
        echo esc_html( $email );
        return;
    }

    if ( 'akishima_mail_state' === $column ) {
        echo esc_html( akishima_contact_inquiry_mail_status_label( $post_id ) );
    }
}
add_action( 'manage_contact_inquiry_posts_custom_column', 'akishima_contact_inquiry_admin_column_content', 10, 2 );

/**
 * 一覧の行アクション（クイック編集を非表示）
 */
function akishima_contact_inquiry_row_actions( $actions, $post ) {
    if ( 'contact_inquiry' !== $post->post_type ) {
        return $actions;
    }

    unset( $actions['inline hide-if-no-js'] );

    return $actions;
}
add_filter( 'post_row_actions', 'akishima_contact_inquiry_row_actions', 10, 2 );

/**
 * 詳細画面: 送信内容（読み取り専用）
 */
function akishima_contact_inquiry_add_meta_box() {
    add_meta_box(
        'akishima-contact-inquiry-details',
        '送信内容',
        'akishima_contact_inquiry_render_meta_box',
        'contact_inquiry',
        'normal',
        'high'
    );
}
add_action( 'add_meta_boxes_contact_inquiry', 'akishima_contact_inquiry_add_meta_box' );

function akishima_contact_inquiry_render_meta_box( $post ) {
    $name  = get_post_meta( $post->ID, '_contact_name', true );
    $email = get_post_meta( $post->ID, '_contact_email', true );
    ?>
    <table class="form-table" role="presentation">
        <tr>
            <th scope="row">受信日時</th>
            <td><?php echo esc_html( get_the_date( 'Y年n月j日 H:i', $post ) ); ?></td>
        </tr>
        <tr>
            <th scope="row">お名前</th>
            <td><?php echo esc_html( $name ); ?></td>
        </tr>
        <tr>
            <th scope="row">メールアドレス</th>
            <td>
                <?php if ( $email ) : ?>
                    <a href="<?php echo esc_url( 'mailto:' . $email ); ?>"><?php echo esc_html( $email ); ?></a>
                <?php endif; ?>
            </td>
        </tr>
        <tr>
            <th scope="row">お問い合わせ内容</th>
            <td><?php echo nl2br( esc_html( $post->post_content ) ); ?></td>
        </tr>
        <tr>
            <th scope="row">メール通知</th>
            <td><?php echo esc_html( akishima_contact_inquiry_mail_status_label( $post->ID ) ); ?></td>
        </tr>
    </table>
    <?php
}
