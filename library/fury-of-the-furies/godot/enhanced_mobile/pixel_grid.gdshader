shader_type canvas_item;

uniform sampler2D palette : filter_nearest;
uniform int cell = 1;

void fragment() {
	ivec2 grid = textureSize(TEXTURE, 0) / cell;
	ivec2 pixel = clamp(ivec2(floor(UV * vec2(grid))), ivec2(0), grid - 1) * cell;
	int index = int(texelFetch(TEXTURE, pixel, 0).r * 255.0 + 0.5);
	COLOR = texelFetch(palette, ivec2(index, 0), 0);
}
