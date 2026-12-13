"""Render how the host resolves an existing worktree and its runtime."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Worktree path selection | Existing implementation\nDotted arrows: ordered runtime decisions',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.3', 'nodesep': '0.35', 'ranksep': '0.58'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false',
               'labelloc': 'c', 'margin': '0.14,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    git = Node('Installation::resolve\nCanonical main and exact Git checkout\nor original path for teardown', nodeid='git')
    layout = Node('WorktreeLayout::state\nPath-derived Compose project\nCheck both runtime roots and legacy cache', nodeid='layout')
    legacy = Node('Legacy mapping\nvar/worktrees/<project>/output\n.runs/compose/<project>', nodeid='legacy')
    sibling = Node('Sibling mapping\nruntime/<project>/output\nruntime/<project>/compose', nodeid='sibling')
    locator = Node('Installation::locator / writeLocator\nValidate existing locator or pin on preparation\nDo not rewrite a valid locator after a branch change', nodeid='locator')
    refuse = Node('Refuse selection\nDo not modify either candidate', nodeid='refuse')
    runtime = Node('Use the selected runtime\nLive source: current Git registration\nAbsent source: surviving locator for teardown', nodeid='runtime')
    proof = Node('WorktreeRemoval::remove\nSource effects still require separate\nref, revision and removal checks', nodeid='proof')

    git >> Edge(label='1. Exact source identity') >> layout
    layout >> Edge(label='2a. Existing legacy state/cache\nor non-sibling source') >> legacy
    layout >> Edge(label='2b. Sibling slot\nwith no legacy state') >> sibling
    layout >> Edge(label='Conflict or alias') >> refuse
    legacy >> Edge(label='3. Check selected path') >> locator
    sibling >> Edge(label='3. Check selected path') >> locator
    locator >> Edge(label='Invalid locator') >> refuse
    locator >> Edge(label='4. Admitted identity') >> runtime
    runtime >> Edge(label='5. Guarded finish only') >> proof
