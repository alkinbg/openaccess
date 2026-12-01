[out:json][timeout:60][maxsize:67108864];
way["highway"](43.844,25.948,43.853,25.961)->.roads;
(
  .roads;
  node(w.roads);
  node["highway"="crossing"](43.844,25.948,43.853,25.961);
  node["kerb"](43.844,25.948,43.853,25.961);
  node["kerb:height"](43.844,25.948,43.853,25.961);
  node["barrier"](43.844,25.948,43.853,25.961);
);
out body qt;
