<?php
/**
 * Closes auth_layout_start.php
 */
?>
    </div>
  </div>
  <aside class="auth-art" aria-hidden="true">
    <svg viewBox="0 0 800 900" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg">
      <defs>
        <linearGradient id="waveFade" x1="0" y1="0" x2="1" y2="1">
          <stop offset="0%" stop-color="#ffffff" stop-opacity="0.55"/>
          <stop offset="100%" stop-color="#ffffff" stop-opacity="0.05"/>
        </linearGradient>
      </defs>
      <g fill="none" stroke="url(#waveFade)" stroke-width="1.4">
        <path d="M-40,180 C120,80 280,280 440,180 S760,80 880,180"/>
        <path d="M-40,240 C120,140 280,340 440,240 S760,140 880,240"/>
        <path d="M-40,300 C120,200 280,400 440,300 S760,200 880,300"/>
        <path d="M-40,360 C120,260 280,460 440,360 S760,260 880,360"/>
        <path d="M-40,420 C120,320 280,520 440,420 S760,320 880,420"/>
        <path d="M-40,480 C120,380 280,580 440,480 S760,380 880,480"/>
        <path d="M-40,540 C120,440 280,640 440,540 S760,440 880,540"/>
        <path d="M-40,600 C120,500 280,700 440,600 S760,500 880,600"/>
        <path d="M-40,660 C120,560 280,760 440,660 S760,560 880,660"/>
        <path d="M-40,720 C120,620 280,820 440,720 S760,620 880,720"/>
        <path d="M-40,120 C160,40 300,220 460,120 S780,40 900,140"/>
        <path d="M-20,780 C140,700 300,860 480,760 S780,680 900,780"/>
      </g>
    </svg>
    <div class="auth-art-caption">
      <h2><?= htmlspecialchars($authArtTitle ?? 'Payroll, simplified.') ?></h2>
      <p><?= htmlspecialchars($authArtSub ?? 'Create, review, and export payslips from one calm workspace.') ?></p>
    </div>
  </aside>
</div>
</body>
</html>
