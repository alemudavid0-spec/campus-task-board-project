<?php
/** Closes the layout opened in includes/header.php. */
?>
<?php if (!empty($isWorkspace)): ?>
                <footer class="app-footer">
                    <p>&copy; <?= e($year) ?> Campus Task Board &middot; Wachemo University, Hossana</p>
                    <p>SEng3132 Internet Programming &middot; HTML, CSS, Vanilla JS, PHP (PDO) &amp; MySQL</p>
                </footer>
            </main>
        </div>
    </div>
<?php else: ?>
    </main>

    <footer class="site-footer">
        <div class="container footer__grid">
            <div class="footer__brand">
                <a class="brand brand--footer" href="<?= e(url('index.php')) ?>">
                    <span class="brand__mark" aria-hidden="true"><?= icon('zap') ?></span>
                    <span class="brand__text">
                        <strong>Campus Board</strong>
                        <small>Wachemo University</small>
                    </span>
                </a>
                <p class="footer__about">Short, real campus tasks that help Wachemo University students earn experience, feedback, and a verified portfolio — paid in Ethiopian Birr.</p>
                <div class="footer__badges">
                    <span class="chip chip--dark">Hossana, Ethiopia</span>
                    <span class="chip chip--dark">ETB rewards</span>
                </div>
            </div>

            <div class="footer__col">
                <h2 class="footer__heading">Explore</h2>
                <ul class="footer__links">
                    <li><a href="<?= e(url('index.php')) ?>">Home</a></li>
                    <li><a href="<?= e(url('index.php')) ?>#task-board">Open task board</a></li>
                    <li><a href="<?= e(url('index.php')) ?>#how-it-works">How it works</a></li>
                    <li><a href="<?= e(url('login.php')) ?>">Log in</a></li>
                    <li><a href="<?= e(url('register.php')) ?>">Create an account</a></li>
                </ul>
            </div>

            <div class="footer__col">
                <h2 class="footer__heading">Task categories</h2>
                <ul class="footer__links">
                    <li><a href="<?= e(url('index.php')) ?>?category=Web%2FIT#task-board">Web/IT</a></li>
                    <li><a href="<?= e(url('index.php')) ?>?category=Design#task-board">Design</a></li>
                    <li><a href="<?= e(url('index.php')) ?>?category=Research#task-board">Research</a></li>
                    <li><a href="<?= e(url('index.php')) ?>?category=Admin#task-board">Admin</a></li>
                </ul>
            </div>

            <div class="footer__col">
                <h2 class="footer__heading">How it works</h2>
                <ul class="footer__plain">
                    <li>Students apply with a short pitch.</li>
                    <li>Providers accept one student and review the work.</li>
                    <li>Approved tasks become verified portfolio proof.</li>
                </ul>
            </div>
        </div>

        <div class="container footer__bottom">
            <p>&copy; <?= e($year) ?> Campus Task Board. SEng3132 Internet Programming &middot; Department of Software Engineering &middot; Wachemo University.</p>
            <p>Built with HTML, CSS, Vanilla JavaScript, PHP (PDO) &amp; MySQL. 100% offline.</p>
        </div>
    </footer>
<?php endif; ?>
</body>
</html>
