[out:json][timeout:90];
{{geocodeArea:Ruse, Bulgaria}}->.city;
(
  way["highway"~"^(footway|pedestrian|steps|path)$"](area.city);
  way["sidewalk"](area.city);
  nwr["kerb"](area.city);
  nwr["wheelchair"](area.city);
  way["incline"](area.city);
  way["ramp"](area.city);
  node["highway"="crossing"](area.city);
);
out geom;
