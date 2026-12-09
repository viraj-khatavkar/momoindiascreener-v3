<template>
    <span aria-hidden="true" class="paper-fir pointer-events-none relative block aspect-[116/145] shrink-0">
        <i class="pot"></i><i class="lower"></i><i class="middle"></i><i class="crown"></i><i class="star"></i>
    </span>
</template>

<style scoped>
.paper-fir i {
    position: absolute;
    display: block;
}
.pot {
    left: 37%;
    top: 80%;
    width: 26%;
    height: 18%;
    background: linear-gradient(102deg, #cdac8c 52%, #a48770 53%);
    clip-path: polygon(0 0, 100% 0, 82% 100%, 18% 100%);
}
.lower,
.middle,
.crown {
    clip-path: polygon(50% 0, 70% 40%, 65% 39%, 100% 89%, 83% 86%, 86% 94%, 50% 100%, 12% 94%, 17% 85%, 0 90%, 36% 37%, 31% 40%);
}
.lower {
    left: 2%;
    top: 34%;
    width: 96%;
    height: 50%;
    background: linear-gradient(102deg, #739589 47%, #30564e 48%);
}
.middle {
    left: 14%;
    top: 22%;
    width: 74%;
    height: 45%;
    background: linear-gradient(99deg, #9cb6a7 48%, #477268 49%);
}
.crown {
    left: 25%;
    top: 10%;
    width: 51%;
    height: 40%;
    background: linear-gradient(95deg, #abc5b6 48%, #577f73 49%);
}
.star {
    left: 39%;
    top: 0;
    width: 22%;
    aspect-ratio: 1;
    background: linear-gradient(102deg, #efd18a 47%, #c19348 49%);
    clip-path: polygon(50% 0, 63% 33%, 99% 38%, 72% 62%, 80% 98%, 50% 80%, 20% 98%, 28% 62%, 1% 38%, 37% 33%);
}
</style>
