<div class="col-md-6 col-lg-4" data-aos="zoom-in" data-aos-duration="600">
    <div class="card mb-4 choose-plan--choose plan-card" data-code="<?= h($plan['code']) ?>" data-name="<?= h($plan['name']) ?>"
        style="box-shadow: 0px 0px 44px -20px <?= h($plan['color']) ?>;">
        <img class="card-img-top mb-3" src="helper/plan/<?= h($plan['img_cover']) ?>" alt="">
        <div class="card-body d-flex flex-column">
            <h5 class="card-title text-center"><?= h($plan['name']) ?></h5>
            <p class="text-center m-0">เลือกเป็นอันดับ 1 แล้ว <?= (int)$plan['num_first'] ?> คน</p>
            <hr>
            <div class="hide-dot flex-grow-1">
                <ul>
                    <?php foreach (planCriteria($student, $plan) as $rule) : ?>
                        <li>
                            <i class="<?= $rule['ok'] ? 'bi bi-check-lg text-success' : 'bi bi-x-lg text-danger' ?>"
                                aria-label="<?= $rule['ok'] ? 'ผ่านเกณฑ์' : 'ไม่ผ่านเกณฑ์' ?>"></i>
                            <?= h($rule['label']) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="text-center">
                <?php if ($isOpen) : ?>
                    <button class="btn btn-primary animated-button plan-toggle" type="button">เลือกแผนนี้</button>
                <?php else : ?>
                    <p class="text-danger">ปิดรับสมัครแล้ว</p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
