"""Render the guarded dependency retirement flow."""
from pathlib import Path

from diagrams import Diagram, Edge, Node

with Diagram(
    'Guarded dependency retirement | Existing implementation\nDotted arrows: ordered host runtime flow',
    filename=str(Path(__file__).with_suffix('')),
    show=False,
    direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'pad': '0.3', 'ranksep': '0.65', 'splines': 'polyline'},
    node_attr={'fontname': 'DejaVu Sans', 'shape': 'box', 'fixedsize': 'false', 'labelloc': 'c',
               'width': '1.5', 'height': '0.6', 'margin': '0.15,0.1'},
    edge_attr={'fontname': 'DejaVu Sans', 'style': 'dotted'},
):
    finish = Node('WorktreeRemoval::remove\nTask down, publication, source, hooks', nodeid='finish')
    qualify = Node('DependencyRetirement::retire\nList four ignored roots and check physical ancestry', nodeid='qualify')
    protect = Node('SourceProtection::check\nCheck consumers and filesystem protections', nodeid='protect')
    hold = Node('Hold source\nNo dependency root removed', nodeid='hold')
    recheck = Node('Repeat Git and selection checks\nCheck native protections across all entries', nodeid='recheck')
    retire = Node('Recheck Docker and host consumers before first deletion\nRepeat at entry boundaries after five seconds\nRecheck entry and parent identities before unlink or rmdir', nodeid='retire')
    partial = Node('Stop on failure\nPrior removals are not rolled back', nodeid='partial')
    final = Node('WorktreeRemoval::remove\nRepeat source and hook guards before non-force Worktrunk', nodeid='final')
    private = Node('Keep other ignored files\nReport the remaining source hold', nodeid='private')

    finish >> Edge(label='1. Verified published feature worktree') >> qualify
    qualify >> Edge(label='2. Present roots qualify') >> protect
    qualify >> Edge(label='Alias, tracked entry or unsafe root') >> hold
    qualify >> Edge(label='No installs present') >> final
    protect >> Edge(label='Consumer or filesystem hold') >> hold
    protect >> Edge(label='3. Initial guards pass') >> recheck
    recheck >> Edge(label='Mismatch or protected entry') >> hold
    recheck >> Edge(label='Whole selection passes') >> retire
    retire >> Edge(label='A consumer scan, entry check or removal fails') >> partial
    retire >> Edge(label='4. On success') >> final
    final >> Edge(label='Other ignored data remains') >> private
